<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Sessions\Enrolments\Enrolment;
use Carbon\CarbonImmutable;

/**
 * The exit of trainees (Marchés M5): the day they left (a dated exit or
 * abandon, otherwise the end of their session once passed, Paris) and their
 * situation then and six months later. Read by Marches and Documents, in two
 * queries whatever the number of enrolments.
 */
final class Exits
{
    /** The families of the exit situations (`meta.family`); a situation without one reads as `other`. */
    public const FAMILIES = ['employment', 'training', 'seeking', 'other'];

    /**
     * The exit day of an enrolment: its leaving day, otherwise the end of its
     * session once passed (Paris); null while the trainee is still in.
     */
    public static function exitOn(?string $leftOn, string $sessionEndsOn): ?string
    {
        if ($leftOn !== null) {
            return $leftOn;
        }

        return $sessionEndsOn <= CarbonImmutable::now('Europe/Paris')->toDateString() ? $sessionEndsOn : null;
    }

    /**
     * @param  list<string>  $enrolmentIds
     * @return array<string, array{exit_on: ?string, exit_situation: ?array{id: string, label: string, family: string}, followup_situation: ?array{id: string, label: string, family: string}, followup_on: ?string, entered_on: ?string, left_on: ?string, abandon_reason: ?string}>
     */
    public static function forEnrolments(array $enrolmentIds): array
    {
        if ($enrolmentIds === []) {
            return [];
        }
        $rows = Enrolment::query()->join('training_sessions', 'training_sessions.id', '=', 'enrolments.training_session_id')
            ->whereIn('enrolments.id', array_values(array_unique($enrolmentIds)))
            ->get(['enrolments.id', 'enrolments.left_on', 'enrolments.entered_on', 'enrolments.abandon_reason_id', 'enrolments.exit_situation_id', 'enrolments.followup_situation_id', 'enrolments.followup_on', 'training_sessions.ends_on as session_ends_on']);
        $itemIds = $rows->pluck('exit_situation_id')->merge($rows->pluck('followup_situation_id'))->merge($rows->pluck('abandon_reason_id'))->filter()->unique()->values()->all();
        $items = $itemIds === [] ? collect() : ReferenceItem::query()->withTrashed()->whereIn('id', $itemIds)->get(['id', 'label', 'meta'])->keyBy('id');
        $situation = function (?string $id) use ($items): ?array {
            $item = $id === null ? null : $items->get($id);

            return $item === null ? null : ['id' => $item->id, 'label' => $item->label, 'family' => (string) ($item->meta['family'] ?? 'other')];
        };

        $out = [];
        foreach ($rows as $row) {
            $out[$row->id] = [
                'exit_on' => self::exitOn($row->left_on?->toDateString(), CarbonImmutable::parse($row->getAttribute('session_ends_on'))->toDateString()),
                'exit_situation' => $situation($row->exit_situation_id),
                'followup_situation' => $situation($row->followup_situation_id),
                'followup_on' => $row->followup_on?->toDateString(),
                'entered_on' => $row->entered_on?->toDateString(),
                'left_on' => $row->left_on?->toDateString(),
                'abandon_reason' => $row->abandon_reason_id === null ? null : $items->get($row->abandon_reason_id)?->label,
            ];
        }

        return $out;
    }
}
