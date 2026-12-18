<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\EntrySituation;
use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * « Faire remplir sa fiche »: the personal link of a candidature registered
 * to an information meeting. One link per meeting and candidature, the same
 * by e-mail, on the printed convocation and as an on-screen QR code; valid
 * LINK_DAYS days, closed once the record is sent. The record received is
 * filed with its candidature (InfoMeetingEntry::candidature_id).
 */
final class InfoMeetingInvitations
{
    public const LINK_DAYS = 30;

    public const TEMPLATE = 'info_meeting_invitation';

    public const NO_EMAIL = 'Ce candidat n\'a pas d\'adresse e-mail : imprimez sa convocation ou montrez son QR code.';

    public const SUBMITTED = 'Ce candidat a déjà rempli sa fiche.';

    public static function registerTemplate(): void
    {
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::TEMPLATE,
            label: 'Fiche à remplir avant une info collective',
            description: 'Envoyé depuis les « Inscrits » d\'une info collective ; {lien} est le lien personnel où le candidat remplit sa fiche.',
            subject: 'Votre fiche pour l\'info collective du {date} - {organisme}',
            body: "Bonjour {prenom},\n\nVous êtes inscrit(e) à l'info collective « {intitule} » le {date} à {heure}{lieu}.\n\nMerci de remplir votre fiche sur votre lien personnel, avant le {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: [
                'prenom' => ['prénom du candidat', 'Léa'],
                'nom' => ['nom du candidat', 'Durand'],
                'intitule' => ['intitulé de l\'info collective', 'Info collective Hôtellerie'],
                'date' => ['jour de l\'info collective', '18/12/2026'],
                'heure' => ['heure de début', '14:00'],
                'lieu' => ['lieu, précédé de « , »', ', Salle 2'],
                'lien' => ['lien personnel de la fiche', 'https://tms.exemple.fr/info-collective/fiche/…'],
                'date_limite' => ['dernier jour du lien', '14/01/2027'],
                'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
            ],
            required: ['lien'],
        ));
    }

    /**
     * The link of the candidature (made at the first call, renewed once
     * expired). 409 once the record is sent.
     *
     * @return array{invitation: InfoMeetingInvitation, token: string}
     */
    public function link(InfoMeeting $meeting, Candidature $candidature): array
    {
        return DB::transaction(function () use ($meeting, $candidature): array {
            $invitation = InfoMeetingInvitation::query()->where('info_meeting_id', $meeting->id)
                ->where('candidature_id', $candidature->id)->lockForUpdate()->first();
            if ($invitation?->submitted_at !== null) {
                throw new UserFacingHttpException(409, self::SUBMITTED);
            }
            if ($invitation !== null && $invitation->expires_at->isFuture()) {
                return ['invitation' => $invitation, 'token' => $invitation->token_encrypted];
            }
            $token = Str::random(40);
            $invitation ??= new InfoMeetingInvitation(['info_meeting_id' => $meeting->id, 'candidature_id' => $candidature->id]);
            $invitation->fill([
                'token_hash' => hash('sha256', $token),
                'token_encrypted' => $token,
                'expires_at' => CarbonImmutable::now('Europe/Paris')->addDays(self::LINK_DAYS)->endOfDay(),
            ])->save();

            return ['invitation' => $invitation, 'token' => $token];
        });
    }

    public static function url(string $token): string
    {
        return url('/info-collective/fiche/'.$token);
    }

    /**
     * Mails the link (queued). ValidationException without an address.
     */
    public function email(InfoMeeting $meeting, Candidature $candidature): void
    {
        $to = (string) (app(Fiches::class)->personEmails([$candidature->person_id])[$candidature->person_id] ?? '');
        if ($to === '') {
            throw ValidationException::withMessages(['email' => self::NO_EMAIL]);
        }
        ['invitation' => $invitation, 'token' => $token] = $this->link($meeting, $candidature);
        $text = $this->message($meeting, $candidature, $invitation, $token);
        InfoMeetingInvitation::query()->whereKey($invitation->id)->toBase()
            ->update(['email_status' => InfoMeetingInvitation::PENDING, 'email_error' => null]);
        SendInfoMeetingInvitation::dispatch($invitation->id, $to, $text['subject'], $text['body']);
    }

    /**
     * Mails every registered candidature whose record is not sent.
     *
     * @return array{sent: int, without_email: int}
     */
    public function emailAll(InfoMeeting $meeting): array
    {
        $sent = 0;
        $without = 0;
        foreach ($this->pending($meeting) as $candidature) {
            try {
                $this->email($meeting, $candidature);
                $sent++;
            } catch (ValidationException) {
                $without++;
            }
        }

        return ['sent' => $sent, 'without_email' => $without];
    }

    /**
     * The registered candidatures whose record is not sent yet, by name.
     *
     * @return list<Candidature>
     */
    public function pending(InfoMeeting $meeting): array
    {
        $done = InfoMeetingInvitation::query()->where('info_meeting_id', $meeting->id)->whereNotNull('submitted_at')->pluck('candidature_id')->all();
        $rows = Candidature::query()->where('info_meeting_id', $meeting->id)->whereNotIn('id', $done)->get();
        $names = app(Fiches::class)->personLabels($rows->pluck('person_id')->unique()->values()->all());

        return $rows->sortBy(fn (Candidature $c) => Str::lower(Str::ascii($names[$c->person_id]['label'] ?? '')))->values()->all();
    }

    /**
     * The usable invitation of a token: not expired, not used, its
     * candidature still registered to its meeting (both out of the trash).
     */
    public static function findByToken(string $token): ?InfoMeetingInvitation
    {
        $invitation = InfoMeetingInvitation::query()->where('token_hash', hash('sha256', $token))->first();
        if ($invitation === null || $invitation->submitted_at !== null || $invitation->expires_at->isPast()) {
            return null;
        }
        $meeting = InfoMeeting::query()->find($invitation->info_meeting_id);
        $registered = $meeting !== null && InfoMeetingDas::enabled($meeting->das_id)
            && Candidature::query()->whereKey($invitation->candidature_id)->where('info_meeting_id', $invitation->info_meeting_id)->exists();

        return $registered ? $invitation : null;
    }

    /**
     * Files the record with its candidature and closes the link; null when
     * the record was already sent (a second click while the first was saved).
     *
     * @param  array<string, mixed>  $clean  EntryForm::validate()
     */
    public function submit(InfoMeetingInvitation $invitation, array $clean): ?InfoMeetingEntry
    {
        return DB::transaction(function () use ($invitation, $clean): ?InfoMeetingEntry {
            $locked = InfoMeetingInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            if ($locked->submitted_at !== null) {
                return null;
            }
            $meeting = InfoMeeting::query()->findOrFail($locked->info_meeting_id);
            $entry = app(InfoMeetingEntries::class)->submit($meeting, $clean, InfoMeetingEntry::PUBLIC, null, $locked->candidature_id);
            $locked->forceFill(['submitted_at' => CarbonImmutable::now()])->save();

            return $entry;
        });
    }

    /** Whether the token is a personal link whose record was already sent (« fiche envoyée », nothing else shown). */
    public static function isUsed(string $token): bool
    {
        return InfoMeetingInvitation::query()->where('token_hash', hash('sha256', $token))->whereNotNull('submitted_at')->exists();
    }

    /**
     * What is already known of the candidate, to fill the personal form in:
     * the person (CRM) and the candidature (France Travail id, last diploma,
     * additional fields, training if the meeting presents it). Reference
     * values no longer offered are left out; never the consent.
     *
     * @param  array<string, mixed>  $fields  EntryForm::fields()
     * @return array<string, mixed>
     */
    public static function prefill(InfoMeetingInvitation $invitation, InfoMeeting $meeting, array $fields): array
    {
        $candidature = Candidature::query()->find($invitation->candidature_id);
        if ($candidature === null) {
            return [];
        }
        $person = app(Trainees::class)->comparable($candidature->person_id) ?? [];
        $offered = fn (string $key, ?string $value) => $value !== null && in_array($value, array_column($fields[$key], 'value'), true) ? $value : null;
        $text = fn (?string $value) => $value ?? '';
        $customIds = array_column($fields['custom_fields'], 'id');

        return [
            'civility' => $person['civility'] ?? null,
            'first_name' => $text($person['first_name'] ?? null),
            'last_name' => $text($person['last_name'] ?? null),
            'birth_date' => $text($person['birth_date'] ?? null),
            'mobile' => $text($person['mobile'] ?? null),
            'email' => $text($person['email'] ?? null),
            'address_line1' => $text($person['address_line1'] ?? null),
            'address_line2' => $text($person['address_line2'] ?? null),
            'postal_code' => $text($person['postal_code'] ?? null),
            'city' => $text($person['city'] ?? null),
            'professional_situation_id' => $offered('situations', $person['professional_situation_id'] ?? null),
            'education_level_id' => $offered('education_levels', $person['education_level_id'] ?? null),
            'last_diploma' => $text($candidature->last_diploma),
            'france_travail_id' => $text($candidature->france_travail_id),
            'training_ids' => $candidature->training_id !== null && in_array($candidature->training_id, $meeting->trainingIds(), true) ? [$candidature->training_id] : [],
            'custom_values' => array_intersect_key($candidature->custom_values ?? [], array_flip($customIds)),
            ...($fields['region'] === null ? [] : ['region' => self::regionPrefill($candidature)]),
        ];
    }

    /**
     * « Votre situation » as known: identity of the person (never the NIR,
     * left empty to type) and situation at entry of the candidature.
     *
     * @return array<string, mixed>
     */
    private static function regionPrefill(Candidature $candidature): array
    {
        $identity = app(Trainees::class)->identities([$candidature->person_id])[$candidature->person_id] ?? [];
        $out = [];
        foreach (Trainees::ADMINISTRATIVE as $key) {
            $out[$key] = $key === 'nir' ? '' : ($identity[$key] ?? null);
        }

        return [...$out, ...array_filter(EntrySituation::of($candidature), fn ($v) => $v !== null)];
    }

    /** The first name of the candidate, for the greeting of the form. */
    public static function firstName(InfoMeetingInvitation $invitation): ?string
    {
        $personId = Candidature::query()->whereKey($invitation->candidature_id)->value('person_id');

        return is_string($personId) ? (app(Fiches::class)->personLabels([$personId])[$personId]['first_name'] ?? null) : null;
    }

    /**
     * Where each registered candidature is: none, sent (by e-mail), submitted,
     * validated.
     *
     * @param  list<string>  $candidatureIds
     * @return array<string, string>
     */
    public static function states(InfoMeeting $meeting, array $candidatureIds): array
    {
        $states = [];
        foreach (InfoMeetingInvitation::query()->where('info_meeting_id', $meeting->id)->whereIn('candidature_id', $candidatureIds)->get() as $i) {
            $states[$i->candidature_id] = $i->submitted_at !== null ? 'submitted' : ($i->email_status === InfoMeetingInvitation::SENT ? 'sent' : 'none');
        }
        $validated = InfoMeetingEntry::query()->where('info_meeting_id', $meeting->id)->where('status', InfoMeetingEntry::VALIDATED)
            ->whereIn('candidature_id', $candidatureIds)->pluck('candidature_id')->all();
        foreach ($validated as $id) {
            $states[(string) $id] = 'validated';
        }

        return $states;
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function message(InfoMeeting $meeting, Candidature $candidature, InfoMeetingInvitation $invitation, string $token): array
    {
        $person = app(Fiches::class)->personLabels([$candidature->person_id])[$candidature->person_id] ?? null;
        $start = $meeting->starts_at->setTimezone('Europe/Paris');

        return app(MailTemplates::class)->render(self::TEMPLATE, [
            'prenom' => (string) ($person['first_name'] ?? ''),
            'nom' => (string) ($person['last_name'] ?? ''),
            'intitule' => $meeting->title,
            'date' => $start->format('d/m/Y'),
            'heure' => $start->format('H:i'),
            'lieu' => $meeting->location ? ', '.$meeting->location : '',
            'lien' => self::url($token),
            'date_limite' => $invitation->expires_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
    }
}
