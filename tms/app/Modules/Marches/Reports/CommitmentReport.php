<?php

namespace App\Modules\Marches\Reports;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\Orientation\LotOrientation;
use App\Modules\Marches\Places\PlaceCounts;
use Carbon\CarbonImmutable;

/**
 * The report of a commitment (Marchés M6a), as of today (Paris): its header,
 * one block per lot and their total, assembled from the services of its page
 * (PlaceCounts, Consumption, LotOrientation) so the figures never differ. A
 * total is null as soon as one lot lacks the figure (no misleading partial
 * sum). Nothing is stored; a fixed number of queries.
 */
final class CommitmentReport
{
    /**
     * @return array{header: array<string, ?string>, lots: list<array<string, mixed>>, total: array<string, mixed>}
     */
    public static function for(PublicCommitment $c): array
    {
        $lots = $c->lots()->orderBy('position')->orderBy('number')->get();
        $lotIds = $lots->pluck('id')->all();
        $lotTrainings = CommitmentLotTraining::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'training_id'])->groupBy('lot_id');
        $trainings = app(Trainings::class)->findMany($lotTrainings->flatten()->pluck('training_id')->unique()->values()->all());
        $consumption = Consumption::forCommitments([$c->id])[$c->id];
        $counts = PlaceCounts::forLots($lotIds);
        $orientation = LotOrientation::forLots($lotIds);

        $rows = $lots->map(fn (CommitmentLot $lot) => [
            'id' => $lot->id,
            'number' => $lot->number,
            'title' => $lot->title,
            'training_titles' => ($lotTrainings[$lot->id] ?? collect())->map(fn ($t) => $trainings[$t->training_id]->title ?? null)->filter()->sort()->values()->all(),
            'places' => $counts[$lot->id],
            'ordered' => $consumption['lots'][$lot->id]['ordered'],
            'consumed' => $consumption['lots'][$lot->id]['total'],
            // « session » lots (spec 2026-12-15): sessions realised and cancelled billed; null otherwise.
            'sessions' => $consumption['lots'][$lot->id]['sessions'] ?? null,
            'prescribers' => $orientation[$lot->id]['prescribers'],
            'exits' => $orientation[$lot->id]['exits'],
        ])->values()->all();

        return [
            'header' => self::header($c),
            'lots' => $rows,
            'total' => [
                'places' => self::sum(array_column($rows, 'places')),
                'ordered' => self::sum(array_column($rows, 'ordered')),
                'consumed' => $consumption['commitment'],
                'exits' => [
                    'at_exit' => self::sum(array_map(fn (array $e) => $e['at_exit'], array_column($rows, 'exits'))),
                    'at_six_months' => self::sum(array_map(fn (array $e) => $e['at_six_months'], array_column($rows, 'exits'))),
                ],
            ],
        ];
    }

    /** @return array<string, ?string> the commitment as printed on top of its exports, as of today (Paris). */
    public static function header(PublicCommitment $c): array
    {
        $labels = ReferenceItem::withTrashed()->whereIn('id', array_values(array_filter([$c->type_id, $c->billing_mode_id, $c->das_id])))->pluck('label', 'id')->all();

        return [
            'reference' => $c->reference,
            'title' => $c->title,
            'buyer' => app(Funders::class)->find($c->buyer_organisation_id)['name'] ?? null,
            'type' => $labels[$c->type_id] ?? null,
            'das' => $c->das_id === null ? null : ($labels[$c->das_id] ?? null),
            'billing_mode' => $c->billing_mode_id === null ? null : ($labels[$c->billing_mode_id] ?? null),
            'starts_on' => $c->starts_on->toDateString(),
            'ends_on' => $c->ends_on->toDateString(),
            'responsible' => $c->responsible_user_id === null ? null : User::query()->whereKey($c->responsible_user_id)->value('name'),
            'as_of' => CarbonImmutable::now('Europe/Paris')->toDateString(),
        ];
    }

    /**
     * The key-by-key sum of $rows; null for a key as soon as one row lacks it.
     *
     * @param  list<array<string, ?int>>  $rows
     * @return array<string, ?int>
     */
    private static function sum(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                if (! array_key_exists($key, $out)) {
                    $out[$key] = 0;
                }
                $out[$key] = $out[$key] === null || $value === null ? null : $out[$key] + $value;
            }
        }

        return $out;
    }
}
