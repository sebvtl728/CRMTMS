<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Api\Public\ApiFigures;
use Carbon\CarbonImmutable;

/**
 * The candidatures' indicators of the external dashboard (figures.read):
 * the candidatures created in the period (Paris days) and their current
 * step. One query for both.
 */
final class CandidatureFigures
{
    public static function register(): void
    {
        ApiFigures::register('candidatures.recues', 'Candidatures reçues', 'nombre', fn ($from, $to, $das) => ['valeur' => array_sum(self::byStatus($from, $to, $das))]);
        ApiFigures::register('candidatures.par_etape', 'Candidatures par étape', 'nombre', function ($from, $to, $das): array {
            $counts = self::byStatus($from, $to, $das);
            $detail = [];
            foreach (CandidatureStatus::cases() as $status) {
                if (($counts[$status->value] ?? 0) > 0) {
                    $detail[] = ['libelle' => $status->label(), 'valeur' => $counts[$status->value]];
                }
            }

            return ['valeur' => null, 'detail' => $detail];
        });
    }

    /** @return array<string, int> count per status */
    public static function byStatus(CarbonImmutable $from, CarbonImmutable $to, ?string $dasId): array
    {
        return once(fn (): array => Candidature::query()
            ->where('created_at', '>=', $from->startOfDay())
            ->where('created_at', '<', $to->addDay()->startOfDay())
            ->when($dasId !== null, fn ($q) => $q->where('das_id', $dasId))
            ->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all());
    }
}
