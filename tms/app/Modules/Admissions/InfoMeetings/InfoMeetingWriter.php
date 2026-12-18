<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Support\Rules;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Creates and changes an information meeting (spec § 5.1): its DAS (frozen
 * once a record is validated), the trainings of that DAS it presents (one
 * ticked by a record stays), dates of one Paris day, place, origin given to
 * the candidatures and responsible.
 */
final class InfoMeetingWriter
{
    public const MAX_TRAININGS = 30;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $by): InfoMeeting
    {
        [$values, $trainingIds] = $this->validated($data, null, $by);

        return DB::transaction(function () use ($values, $trainingIds, $by): InfoMeeting {
            $meeting = new InfoMeeting([...$values, 'responsible_user_id' => $values['responsible_user_id'] ?? $by->id]);
            $meeting->created_by = $by->id;
            $meeting->updated_by = $by->id;
            $meeting->save();
            self::syncTrainings($meeting, $trainingIds);

            return $meeting->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(InfoMeeting $meeting, array $data, User $by): InfoMeeting
    {
        return DB::transaction(function () use ($meeting, $data, $by): InfoMeeting {
            $meeting = InfoMeeting::query()->lockForUpdate()->findOrFail($meeting->id);
            [$values, $trainingIds] = $this->validated($data, $meeting, $by);
            $meeting->fill($values)->save();
            self::syncTrainings($meeting, $trainingIds);

            return $meeting->refresh();
        });
    }

    public function trash(InfoMeeting $meeting): void
    {
        $meeting->delete();
    }

    /** The origin of the latest meeting of the organisme (create form default). */
    public static function defaultOrigin(): ?string
    {
        /** @var string|null */
        return InfoMeeting::withTrashed()->orderByDesc('created_at')->orderByDesc('id')->value('origin_id');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validated(array $data, ?InfoMeeting $current, User $by): array
    {
        $validator = Validator::make($data, [
            'title' => ['required', 'string', 'max:150'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'ends_at' => ['required', 'date_format:Y-m-d H:i'],
            'location' => ['nullable', 'string', 'max:200'],
            'das_id' => ['required', ...Rules::item(ReferenceList::Das, $current?->das_id)],
            'origin_id' => ['nullable', ...Rules::item(ReferenceList::ContactOrigin, $current?->origin_id)],
            'responsible_user_id' => ['nullable', ...Rules::user($current?->responsible_user_id)],
            'training_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_TRAININGS],
            'training_ids.*' => ['distinct', 'uuid'],
        ], [
            'title.required' => 'Donnez un titre à l\'info collective.',
            'starts_at.*' => 'Indiquez la date et l\'heure de début.',
            'ends_at.*' => 'Indiquez l\'heure de fin.',
            'das_id.required' => 'Choisissez le DAS.',
            'das_id.*' => 'Ce DAS n\'est pas disponible.',
            'origin_id.*' => 'Cette origine n\'est pas disponible.',
            'responsible_user_id.*' => 'Cet utilisateur n\'est pas disponible.',
            'training_ids.required' => 'Choisissez au moins une formation.',
            'training_ids.min' => 'Choisissez au moins une formation.',
            'training_ids.max' => 'Au plus '.self::MAX_TRAININGS.' formations.',
            'training_ids.*.*' => 'Formation inconnue.',
        ]);

        $validator->after(function ($v) use ($data, $current, $by): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $start = CarbonImmutable::createFromFormat('Y-m-d H:i', (string) $data['starts_at'], 'Europe/Paris');
            $end = CarbonImmutable::createFromFormat('Y-m-d H:i', (string) $data['ends_at'], 'Europe/Paris');
            if ($start === null || $end === null || $end->lessThanOrEqualTo($start) || $end->format('Y-m-d') !== $start->format('Y-m-d')) {
                $v->errors()->add('ends_at', 'La fin doit être après le début, le même jour.');
            }
            $dasId = (string) $data['das_id'];
            if ($dasId !== $current?->das_id && ! AdmissionsVisibility::allowsDas($by, Permissions::INFO_MEETINGS_MANAGE, $dasId)) {
                $v->errors()->add('das_id', 'Vous ne gérez pas les candidatures de ce DAS.');
            } elseif ($dasId !== $current?->das_id && ! InfoMeetingDas::enabled($dasId)) {
                $v->errors()->add('das_id', 'Les infos collectives ne sont pas activées pour ce DAS.');
            }
            if ($current !== null && $dasId !== $current->das_id && $current->entries()->where('status', InfoMeetingEntry::VALIDATED)->exists()) {
                $v->errors()->add('das_id', 'Le DAS ne change plus : une fiche a déjà été validée.');
            }
            /** @var list<string> $ids */
            $ids = array_values($data['training_ids']);
            $kept = $current === null ? [] : $current->trainingIds();
            foreach ($ids as $i => $id) {
                $training = app(Trainings::class)->find($id);
                $isNew = ! in_array($id, $kept, true);
                if ($training === null || ($isNew && (! $training->is_active || $training->das_id !== $dasId))) {
                    $v->errors()->add("training_ids.{$i}", 'Choisissez une formation active du DAS de l\'info collective.');
                }
            }
            if ($current !== null) {
                $removed = array_diff($kept, $ids);
                if ($removed !== [] && self::ticked($current, $removed)) {
                    $v->errors()->add('training_ids', 'Une formation cochée par une fiche reçue ne peut plus être retirée.');
                }
            }
        });

        /** @var array<string, mixed> $valid */
        $valid = $validator->validate();
        $values = [
            'title' => trim((string) $valid['title']),
            'starts_at' => CarbonImmutable::createFromFormat('Y-m-d H:i', (string) $valid['starts_at'], 'Europe/Paris'),
            'ends_at' => CarbonImmutable::createFromFormat('Y-m-d H:i', (string) $valid['ends_at'], 'Europe/Paris'),
            'location' => isset($valid['location']) && trim((string) $valid['location']) !== '' ? trim((string) $valid['location']) : null,
            'das_id' => $valid['das_id'],
            'origin_id' => $valid['origin_id'] ?? null,
        ];
        if (array_key_exists('responsible_user_id', $valid) && $valid['responsible_user_id'] !== null) {
            $values['responsible_user_id'] = $valid['responsible_user_id'];
        }

        /** @var list<string> $trainingIds */
        $trainingIds = array_values($valid['training_ids']);

        return [$values, $trainingIds];
    }

    /**
     * Whether a received record (pending or validated) ticked one of $trainingIds.
     *
     * @param  list<string>|array<int, string>  $trainingIds
     */
    private static function ticked(InfoMeeting $meeting, array $trainingIds): bool
    {
        foreach ($meeting->entries()->whereNotNull('data')->cursor() as $entry) {
            /** @var InfoMeetingEntry $entry */
            $ticked = (array) ($entry->data['training_ids'] ?? []);
            if (array_intersect($ticked, $trainingIds) !== []) {
                return true;
            }
        }
        $candidatureIds = $meeting->entries()->where('status', InfoMeetingEntry::VALIDATED)->pluck('candidature_ids')
            ->flatMap(fn ($ids) => is_array($ids) ? $ids : [])->all();

        return $candidatureIds !== [] && Candidature::withTrashed()->whereIn('id', $candidatureIds)->whereIn('training_id', $trainingIds)->exists();
    }

    /**
     * @param  list<string>  $trainingIds
     */
    private static function syncTrainings(InfoMeeting $meeting, array $trainingIds): void
    {
        $table = DB::table(InfoMeeting::TRAININGS_TABLE);
        $current = $meeting->trainingIds();
        (clone $table)->where('info_meeting_id', $meeting->id)->whereNotIn('training_id', $trainingIds)->delete();
        foreach ($trainingIds as $id) {
            if (! in_array($id, $current, true)) {
                (clone $table)->insert(['tenant_id' => $meeting->tenant_id, 'info_meeting_id' => $meeting->id, 'training_id' => $id]);
            }
        }
    }
}
