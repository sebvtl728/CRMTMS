<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Admissions\Candidatures\EntrySituation;
use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The review of the records received at an information meeting (spec § 6):
 * a record « à vérifier » becomes a CRM person (new, or an existing one
 * completed: blanks filled, a different value replaced only when ticked)
 * and one candidature « Identifié » per training ticked; or it is discarded.
 * The typed data are erased once validated.
 */
final class EntryReview
{
    public const NOT_PENDING = 'Cette fiche a déjà été traitée.';

    public const TRAINING_GONE = 'Formation retirée du catalogue : candidature non créée.';

    /** Labels of the compared fields. */
    private const LABELS = [
        'civility' => 'Civilité',
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'birth_date' => 'Date de naissance',
        'email' => 'E-mail',
        'mobile' => 'Portable',
        'address_line1' => 'Adresse',
        'address_line2' => 'Complément d\'adresse',
        'postal_code' => 'Code postal',
        'city' => 'Ville',
        'education_level_id' => 'Niveau de diplôme',
        'professional_situation_id' => 'Situation',
    ];

    private const REFERENCES = ['education_level_id', 'professional_situation_id'];

    public function __construct(
        private readonly Trainees $trainees,
        private readonly CandidatureWriter $candidatures,
    ) {}

    /**
     * The people similar to the record and, for $personId (one of them),
     * the fields whose values differ.
     *
     * The CRM values are shown only to a user who may see that person
     * (otherwise the similar rows give name, birth date and company only).
     *
     * @return array{entry: array<string, mixed>, similar: list<array<string, mixed>>, differences: list<array{field: string, label: string, crm: string, entry: string}>, can_update_person: bool}
     */
    public function preview(InfoMeetingEntry $entry, ?string $personId, User $by): array
    {
        $data = $this->pendingData($entry);
        $linked = self::linked($entry);
        $similar = $linked === null ? $this->trainees->similar($data) : [];
        $personId = $linked['person_id'] ?? $personId;
        $differences = [];
        $canUpdate = false;
        if ($personId !== null && ($linked !== null || in_array($personId, array_column($similar, 'id'), true)) && $this->trainees->mayView($personId, $by)) {
            $crm = $this->trainees->comparable($personId) ?? [];
            $labels = self::labels([...array_values(array_intersect_key($crm, array_flip(self::REFERENCES))), ...array_values(array_intersect_key($data, array_flip(self::REFERENCES)))]);
            foreach (self::LABELS as $field => $label) {
                $mine = $crm[$field] ?? null;
                $theirs = is_string($data[$field] ?? null) && $data[$field] !== '' ? $data[$field] : null;
                if ($mine === null || $theirs === null || self::same($field, $mine, $theirs)) {
                    continue;
                }
                $show = fn (string $v) => in_array($field, self::REFERENCES, true) ? ($labels[$v] ?? '-') : $v;
                $differences[] = ['field' => $field, 'label' => $label, 'crm' => $show($mine), 'entry' => $show($theirs)];
            }
            $canUpdate = $this->trainees->mayUpdate($personId, $by);
        }

        return ['entry' => $this->typed($data), 'similar' => $similar, 'differences' => $differences, 'can_update_person' => $canUpdate, 'linked' => $linked];
    }

    /**
     * Corrects a pending record (a typo seen at the review): checked as the
     * form, the consent kept.
     *
     * @param  array<string, mixed>  $input
     */
    public function correct(InfoMeetingEntry $entry, array $input, User $by): InfoMeetingEntry
    {
        $meeting = $entry->meeting()->firstOrFail();
        $clean = EntryForm::validate($meeting, self::withoutNir($input, $by), requireConsent: false);

        return DB::transaction(function () use ($entry, $clean): InfoMeetingEntry {
            $locked = $this->lock($entry);
            // The NIR is never shown back to the reviewer: a correction keeps the one typed.
            $nir = $locked->data['region']['nir'] ?? null;
            if (is_string($nir) && isset($clean['region']) && ! isset($clean['region']['nir'])) {
                $clean['region']['nir'] = $nir;
            }
            $locked->forceFill(['data' => $clean])->save();

            return $locked;
        });
    }

    /**
     * The typed record for the review: values as typed, references and
     * trainings by their labels.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function typed(array $data): array
    {
        $labels = self::labels([$data['education_level_id'] ?? null, $data['professional_situation_id'] ?? null]);
        $titles = [];
        foreach (InfoMeetingPresenter::trainings(array_values(array_filter((array) ($data['training_ids'] ?? []), 'is_string'))) as $t) {
            $titles[] = $t['title'];
        }

        return [
            ...array_intersect_key($data, array_flip([...EntryForm::PERSON_FIELDS, 'last_diploma', 'france_travail_id', 'custom_values', 'training_ids'])),
            'education_level' => $labels[$data['education_level_id'] ?? ''] ?? null,
            'professional_situation' => $labels[$data['professional_situation_id'] ?? ''] ?? null,
            'training_titles' => $titles,
            // « Votre situation »: values to correct (never the NIR) and labelled rows.
            'region' => is_array($data['region'] ?? null) ? array_diff_key($data['region'], ['nir' => true]) : null,
            'region_rows' => is_array($data['region'] ?? null) ? EntryForm::regionRows($data['region']) : [],
        ];
    }

    /**
     * Validates a pending record: the person ($choice['person_id'], one of
     * the similar people, or null for a new one), then the candidatures.
     * Notes say what was not created.
     *
     * @param  array{person_id?: string|null, replace?: list<string>}  $choice
     * @return array{entry: InfoMeetingEntry, notes: list<string>}
     */
    public function validate(InfoMeetingEntry $entry, array $choice, User $by): array
    {
        return DB::transaction(function () use ($entry, $choice, $by): array {
            $locked = $this->lock($entry);
            $meeting = $locked->meeting()->withTrashed()->firstOrFail();
            if ($meeting->trashed()) {
                throw new UserFacingHttpException(409, 'Cette info collective est à la corbeille.');
            }
            /** @var array<string, mixed> $data */
            $data = $locked->data ?? [];
            $data = $this->withoutInactive($data);
            // A personal link (« Faire remplir sa fiche ») is filed with its candidate.
            $linked = self::linked($locked);
            $personId = $linked['person_id'] ?? ($choice['person_id'] ?? null);
            $notes = [];
            $mayWritePerson = true;

            if ($personId === null) {
                $personId = $this->trainees->create([
                    ...array_intersect_key($data, array_flip(EntryForm::PERSON_FIELDS)),
                    'is_individual' => true,
                    'das_ids' => array_filter([self::active($meeting->das_id)]),
                    'confirm_duplicate' => true,
                ]);
            } else {
                if ($linked === null && ! in_array($personId, array_column($this->trainees->similar($data), 'id'), true)) {
                    throw ValidationException::withMessages(['person_id' => 'Choisissez une des personnes semblables.']);
                }
                $replace = array_values(array_intersect($choice['replace'] ?? [], array_keys(self::LABELS)));
                if ($this->trainees->complete($personId, $data, $replace, $by)) {
                    if (self::active($meeting->das_id) !== null) {
                        $this->trainees->addDas($personId, $meeting->das_id);
                    }
                } else {
                    $mayWritePerson = false;
                    $notes[] = 'Fiche de la personne non modifiée : vous n\'avez pas le droit de la modifier.';
                }
            }
            if ($mayWritePerson && is_array($data['region'] ?? null)) {
                $this->completeIdentity($personId, $data['region']);
            }

            $ids = [];
            $completed = [];
            foreach ((array) ($data['training_ids'] ?? []) as $trainingId) {
                $training = app(Trainings::class)->find((string) $trainingId);
                if ($training === null || ! $training->is_active) {
                    $notes[] = self::TRAINING_GONE;

                    continue;
                }
                $open = self::openCandidature($personId, $training->id);
                if ($open !== null) {
                    self::completeCandidature($open, $data, $by);
                    self::register($open, $meeting, $locked);
                    $completed[] = $open->id;
                    $notes[] = "Candidature complétée pour {$training->title}.";

                    continue;
                }
                $ids[] = self::register($this->candidatures->create([
                    'person_id' => $personId,
                    'training_id' => $training->id,
                    'origin_id' => self::active($meeting->origin_id),
                    'responsible_user_id' => self::activeUser($meeting->responsible_user_id) ?? $by->id,
                    'france_travail_id' => $data['france_travail_id'] ?? null,
                    'last_diploma' => $data['last_diploma'] ?? null,
                    'custom_values' => self::stillValid((array) ($data['custom_values'] ?? []), $by),
                    ...self::situation($data),
                ], $by), $meeting, $locked)->id;
            }

            if ($linked !== null) {
                $candidature = Candidature::query()->find($linked['candidature_id']);
                if ($candidature !== null && ! in_array($candidature->id, $completed, true)) {
                    self::completeCandidature($candidature, $data, $by);
                    $notes[] = 'Candidature complétée.';
                }
                // Sent on the meeting day: the candidate is there.
                if ($candidature !== null && $candidature->info_meeting_id === $meeting->id && $candidature->info_meeting_attendance === null
                    && $locked->submitted_at->setTimezone('Europe/Paris')->format('Y-m-d') === $meeting->day()) {
                    $candidature->update(['info_meeting_attendance' => 'present']);
                }
            }

            $locked->forceFill([
                'status' => InfoMeetingEntry::VALIDATED,
                'person_id' => $personId,
                'candidature_ids' => $ids,
                'reviewed_by' => $by->id,
                'reviewed_at' => CarbonImmutable::now(),
                'data' => null,
            ])->save();

            return ['entry' => $locked, 'notes' => $notes];
        });
    }

    public function discard(InfoMeetingEntry $entry, ?string $reason, User $by): InfoMeetingEntry
    {
        $reason = $reason !== null ? trim($reason) : null;
        if ($reason !== null && mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => 'Le motif est trop long.']);
        }

        return DB::transaction(function () use ($entry, $reason, $by): InfoMeetingEntry {
            $locked = $this->lock($entry);
            $locked->forceFill([
                'status' => InfoMeetingEntry::DISCARDED,
                'discard_reason' => $reason === '' ? null : $reason,
                'reviewed_by' => $by->id,
                'reviewed_at' => CarbonImmutable::now(),
            ])->save();

            return $locked;
        });
    }

    /** Validates, as new people, the pending records that resemble nobody; returns how many. */
    public function validateAllWithoutSimilar(InfoMeeting $meeting, User $by): int
    {
        $count = 0;
        foreach ($meeting->entries()->where('status', InfoMeetingEntry::PENDING)->orderBy('submitted_at')->get() as $entry) {
            if ($this->trainees->similar($entry->data ?? []) !== []) {
                continue;
            }
            try {
                $this->validate($entry, ['person_id' => null], $by);
                $count++;
            } catch (ValidationException|UserFacingHttpException) {
                // Left for a review one by one.
            }
        }

        return $count;
    }

    /**
     * A record typed by a manager (consent collected orally): validated at
     * once when it resembles nobody, else left « à vérifier ».
     *
     * @param  array<string, mixed>  $input
     * @return array{entry: InfoMeetingEntry, notes: list<string>}
     */
    public function addByStaff(InfoMeeting $meeting, array $input, User $by): array
    {
        $clean = EntryForm::validate($meeting, self::withoutNir($input, $by), requireConsent: false);

        return DB::transaction(function () use ($meeting, $clean, $by): array {
            $entry = app(InfoMeetingEntries::class)->submit($meeting, $clean, InfoMeetingEntry::STAFF, $by);
            if ($this->trainees->similar($clean) !== []) {
                return ['entry' => $entry, 'notes' => []];
            }

            return $this->validate($entry, ['person_id' => null], $by);
        });
    }

    private function lock(InfoMeetingEntry $entry): InfoMeetingEntry
    {
        $locked = InfoMeetingEntry::query()->lockForUpdate()->findOrFail($entry->id);
        if ($locked->status !== InfoMeetingEntry::PENDING) {
            throw new UserFacingHttpException(409, self::NOT_PENDING);
        }

        return $locked;
    }

    /** @return array<string, mixed> */
    private function pendingData(InfoMeetingEntry $entry): array
    {
        if ($entry->status !== InfoMeetingEntry::PENDING) {
            throw new UserFacingHttpException(409, self::NOT_PENDING);
        }

        return $entry->data ?? [];
    }

    /**
     * $data without the referential values deactivated since it was typed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutInactive(array $data): array
    {
        foreach (self::REFERENCES as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = self::active($data[$key]);
            }
        }
        foreach (array_keys(EntrySituation::LISTS) as $key) {
            if (is_string($data['region'][$key] ?? null) && self::active($data['region'][$key]) === null) {
                unset($data['region'][$key]);
            }
        }

        return $data;
    }

    private static function active(?string $itemId): ?string
    {
        return $itemId !== null && ReferenceItem::query()->whereKey($itemId)->where('is_active', true)->exists() ? $itemId : null;
    }

    /**
     * The custom values still accepted (a field hidden or a choice removed
     * since the record arrived is dropped, never blocking the validation).
     *
     * @param  array<mixed>  $values
     * @return array<string, mixed>
     */
    private static function stillValid(array $values, User $by): array
    {
        $kept = [];
        foreach ($values as $id => $value) {
            try {
                $kept += array_filter(CustomFieldValues::validate(CustomFieldValues::ENTITY, [(string) $id => $value], AdmissionsVisibility::sensitive($by)), fn ($v) => $v !== null);
            } catch (ValidationException) {
                // Dropped.
            }
        }

        return $kept;
    }

    private static function activeUser(?string $userId): ?string
    {
        return $userId !== null && User::query()->whereKey($userId)->whereNull('deactivated_at')->exists() ? $userId : null;
    }

    /**
     * The candidate of a personal record: its candidature and person.
     *
     * @return array{candidature_id: string, person_id: string, number: string, label: string}|null
     */
    public static function linked(InfoMeetingEntry $entry): ?array
    {
        $candidature = $entry->candidature_id === null ? null : Candidature::query()->find($entry->candidature_id, ['id', 'person_id', 'number']);
        if ($candidature === null) {
            return null;
        }
        $label = app(Fiches::class)->personLabels([$candidature->person_id])[$candidature->person_id]['label'] ?? '—';

        return ['candidature_id' => $candidature->id, 'person_id' => $candidature->person_id, 'number' => $candidature->number, 'label' => $label];
    }

    /**
     * Fills the empty values of an open candidature from the record (France
     * Travail id, last diploma, situation at entry, additional fields), never
     * replacing one.
     *
     * @param  array<string, mixed>  $data
     */
    private static function completeCandidature(Candidature $candidature, array $data, User $by): void
    {
        $values = [];
        foreach (['france_travail_id', 'last_diploma'] as $key) {
            if (($candidature->{$key} === null || $candidature->{$key} === '') && is_string($data[$key] ?? null) && $data[$key] !== '') {
                $values[$key] = $data[$key];
            }
        }
        foreach (self::situation($data) as $key => $value) {
            if ($candidature->getAttribute($key) === null) {
                $values[$key] = $value;
            }
        }
        $custom = self::stillValid((array) ($data['custom_values'] ?? []), $by);
        $missing = array_diff_key($custom, $candidature->custom_values ?? []);
        if ($missing !== []) {
            $values['custom_values'] = [...($candidature->custom_values ?? []), ...$missing];
        }
        if ($values !== []) {
            $candidature->update($values);
        }
    }

    /**
     * A candidature opened or completed from a record of the meeting, not
     * registered to any meeting yet, is registered to it (« Suite de l'info
     * collective »), present when the record was sent on the meeting day.
     */
    private static function register(Candidature $candidature, InfoMeeting $meeting, InfoMeetingEntry $entry): Candidature
    {
        if ($candidature->info_meeting_id === null) {
            $onDay = $entry->submitted_at->setTimezone('Europe/Paris')->format('Y-m-d') === $meeting->day();
            $candidature->forceFill(['info_meeting_id' => $meeting->id, 'info_meeting_attendance' => $onDay ? 'present' : null])->save();
        }

        return $candidature;
    }

    private static function openCandidature(string $personId, string $trainingId): ?Candidature
    {
        return Candidature::query()->where('person_id', $personId)->where('training_id', $trainingId)
            ->whereNotIn('status', [CandidatureStatus::Rejected->value, CandidatureStatus::Withdrawn->value])->orderBy('created_at')->first();
    }

    /**
     * A record typed by a user: the NIR only with admissions.sensitive.view
     * (as on the Région form).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function withoutNir(array $input, User $by): array
    {
        if (is_array($input['region'] ?? null) && ! AdmissionsVisibility::sensitive($by)) {
            unset($input['region']['nir']);
        }

        return $input;
    }

    /**
     * The situation at entry typed in « Votre situation » (EntrySituation keys).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function situation(array $data): array
    {
        return is_array($data['region'] ?? null) ? array_intersect_key($data['region'], array_flip(EntrySituation::FIELDS)) : [];
    }

    /**
     * Fills the empty administrative identity of the person from « Votre
     * situation » (never replacing a value), through Crm\Public\Trainees.
     *
     * @param  array<string, mixed>  $region
     */
    private function completeIdentity(string $personId, array $region): void
    {
        $current = $this->trainees->identities([$personId])[$personId] ?? null;
        if ($current === null) {
            return;
        }
        $changes = [];
        foreach (Trainees::ADMINISTRATIVE as $key) {
            if (is_string($region[$key] ?? null) && $region[$key] !== '' && ($current[$key] ?? null) === null) {
                $changes[$key] = $region[$key];
            }
        }
        if ($changes !== []) {
            $this->trainees->updateProfile($personId, $changes);
        }
    }

    private static function same(string $field, string $a, string $b): bool
    {
        if (in_array($field, ['email', 'first_name', 'last_name', 'city'], true)) {
            return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        }
        if (in_array($field, ['mobile', 'postal_code'], true)) {
            return preg_replace('/\D/', '', $a) === preg_replace('/\D/', '', $b);
        }

        return trim($a) === trim($b);
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<string, string>
     */
    private static function labels(array $ids): array
    {
        /** @var array<string, string> */
        return ReferenceItem::query()->whereIn('id', array_values(array_filter($ids, 'is_string')))->pluck('label', 'id')->all();
    }
}
