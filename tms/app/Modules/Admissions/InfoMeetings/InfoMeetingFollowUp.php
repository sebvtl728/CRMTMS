<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Positioning\PositioningSendings;
use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;
use App\Modules\Core\Mail\MailTemplates;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * What follows an information meeting: the present go on to the
 * positioning test then the interview (their candidature stages), the
 * absent are moved to another meeting or reminded by e-mail.
 */
final class InfoMeetingFollowUp
{
    public const TEMPLATE = 'info_meeting_reminder';

    /** How far back « À traiter » looks for meetings to follow up. */
    public const TODO_DAYS = 60;

    public static function registerTemplate(): void
    {
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::TEMPLATE,
            label: 'Relance après une info collective manquée',
            description: 'Envoyé depuis la « Suite » d\'une info collective à un candidat absent ; {prochaines} liste les prochaines infos collectives de sa formation.',
            subject: 'Nous vous attendions à l\'info collective du {date} - {organisme}',
            body: "Bonjour {prenom},\n\nVous étiez inscrit(e) à l'info collective « {intitule} » du {date}, et nous ne vous avons pas vu(e).\n\nVoici les prochaines infos collectives de votre formation :\n{prochaines}\n\nRépondez à ce message pour vous y inscrire.\n\nCordialement,\n{organisme}",
            variables: [
                'prenom' => ['prénom du candidat', 'Léa'],
                'nom' => ['nom du candidat', 'Durand'],
                'intitule' => ['intitulé de l\'info collective manquée', 'Info collective Hôtellerie'],
                'date' => ['jour de l\'info collective manquée', '15/12/2026'],
                'prochaines' => ['prochaines infos collectives de sa formation, une par ligne', '- Info collective Hôtellerie : 08/01/2027 à 14:00, Salle 2'],
                'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
            ],
            required: [],
        ));
    }

    /** The follow-up is shown from the meeting day on. */
    public static function open(InfoMeeting $meeting): bool
    {
        return ! $meeting->trashed() && InfoMeetingRegistrations::canMark($meeting);
    }

    /**
     * Sends the positioning test (tests offered for the training, template
     * filled in) to each present candidate still « Identifié ».
     *
     * @return array{sent: int, skipped: array<string, string>} skipped: name => reason
     */
    public function sendTests(InfoMeeting $meeting, User $by): array
    {
        $sendings = app(PositioningSendings::class);
        $rows = Candidature::query()->where('info_meeting_id', $meeting->id)->where('info_meeting_attendance', 'present')
            ->where('status', CandidatureStatus::Identified->value)->get();
        $names = app(Fiches::class)->personLabels($rows->pluck('person_id')->unique()->values()->all());
        $sent = 0;
        $skipped = [];
        foreach ($rows as $candidature) {
            $name = (string) ($names[$candidature->person_id]['label'] ?? $candidature->number);
            $offered = $sendings->offered($candidature);
            $defaults = $sendings->defaults($candidature);
            if ($candidature->pathway === null) {
                $skipped[$name] = 'parcours à choisir';

                continue;
            }
            if ($offered === []) {
                $skipped[$name] = 'aucun test pour sa formation';

                continue;
            }
            if ($defaults['to'] === '') {
                $skipped[$name] = 'pas d\'adresse e-mail';

                continue;
            }
            try {
                $sendings->send($candidature, ['version_ids' => array_column($offered, 'version_id'), ...$defaults], $by);
                $sent++;
            } catch (ValidationException $e) {
                $skipped[$name] = mb_lcfirst((string) collect($e->errors())->flatten()->first());
            } catch (HttpExceptionInterface $e) {
                $skipped[$name] = mb_lcfirst($e->getMessage());
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /**
     * Moves every absent candidate (not moved yet) to $toMeetingId when it
     * presents their training.
     *
     * @return array{moved: int, skipped: int}
     */
    public function moveAbsents(InfoMeeting $meeting, string $toMeetingId, User $by): array
    {
        $moved = 0;
        $skipped = 0;
        foreach ($this->absents($meeting) as $candidature) {
            try {
                InfoMeetingRegistrations::move($meeting, $candidature, $toMeetingId, $by);
                $moved++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return ['moved' => $moved, 'skipped' => $skipped];
    }

    /**
     * Reminds one absent candidate by e-mail (queued). ValidationException
     * without an address.
     */
    public function remind(InfoMeeting $meeting, Candidature $candidature): void
    {
        $row = InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->where('candidature_id', $candidature->id)
            ->where('attendance', 'absent')->firstOrFail();
        $to = (string) (app(Fiches::class)->personEmails([$candidature->person_id])[$candidature->person_id] ?? '');
        if ($to === '') {
            throw ValidationException::withMessages(['email' => 'Ce candidat n\'a pas d\'adresse e-mail.']);
        }
        $person = app(Fiches::class)->personLabels([$candidature->person_id])[$candidature->person_id] ?? null;
        $text = app(MailTemplates::class)->render(self::TEMPLATE, [
            'prenom' => (string) ($person['first_name'] ?? ''),
            'nom' => (string) ($person['last_name'] ?? ''),
            'intitule' => $meeting->title,
            'date' => $meeting->starts_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'prochaines' => self::nextMeetings($candidature->training_id, $meeting->id),
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ]);
        $row->update(['reminded_at' => CarbonImmutable::now(), 'reminder_status' => InfoMeetingInvitation::PENDING]);
        SendInfoMeetingReminder::dispatch($row->id, $to, $text['subject'], $text['body']);
    }

    /**
     * Reminds every absent candidate not moved nor reminded yet.
     *
     * @return array{sent: int, without_email: int}
     */
    public function remindAbsents(InfoMeeting $meeting): array
    {
        $reminded = InfoMeetingRegistration::query()->where('info_meeting_id', $meeting->id)->whereNotNull('reminded_at')->pluck('candidature_id')->all();
        $sent = 0;
        $without = 0;
        foreach ($this->absents($meeting) as $candidature) {
            if (in_array($candidature->id, $reminded, true)) {
                continue;
            }
            try {
                $this->remind($meeting, $candidature);
                $sent++;
            } catch (ValidationException) {
                $without++;
            }
        }

        return ['sent' => $sent, 'without_email' => $without];
    }

    /**
     * Present candidates still to test and absent ones neither moved nor
     * reminded, on the meetings of the last TODO_DAYS days $user may update.
     */
    public static function todo(User $user): int
    {
        $today = CarbonImmutable::now('Europe/Paris');
        $meetings = AdmissionsVisibility::infoMeetings(InfoMeeting::query(), $user, Permissions::INFO_MEETINGS_MANAGE)
            ->where('starts_at', '<', $today->endOfDay())->where('starts_at', '>=', $today->subDays(self::TODO_DAYS)->startOfDay())
            ->select('info_meetings.id');
        $present = Candidature::query()->whereIn('info_meeting_id', $meetings)->where('info_meeting_attendance', 'present')
            ->where('status', CandidatureStatus::Identified->value)->count();
        $absent = InfoMeetingRegistration::query()->whereIn('info_meeting_id', $meetings)->where('attendance', 'absent')
            ->whereNull('moved_to_meeting_id')->whereNull('reminded_at')->count();

        return $present + $absent;
    }

    /**
     * The upcoming meetings presenting a training, one per line.
     */
    private static function nextMeetings(?string $trainingId, string $exceptId): string
    {
        $lines = [];
        if ($trainingId !== null) {
            $ids = InfoMeeting::query()->where('ends_at', '>=', now())->where('id', '<>', $exceptId)->orderBy('starts_at')->limit(5)->get()
                ->filter(fn (InfoMeeting $m) => in_array($trainingId, $m->trainingIds(), true));
            foreach ($ids as $m) {
                $start = $m->starts_at->setTimezone('Europe/Paris');
                $lines[] = '- '.$m->title.' : '.$start->format('d/m/Y').' à '.$start->format('H:i').($m->location ? ', '.$m->location : '');
            }
        }

        return $lines === [] ? '- (aucune date prévue pour l\'instant : nous vous recontacterons)' : implode("\n", $lines);
    }

    /** @return list<Candidature> absent candidatures still registered to the meeting */
    private function absents(InfoMeeting $meeting): array
    {
        return Candidature::query()->where('info_meeting_id', $meeting->id)->where('info_meeting_attendance', 'absent')->get()->all();
    }
}
