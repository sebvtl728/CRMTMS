<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Api\Public\ApiFigures;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;

/**
 * The sessions' indicators of the external dashboard (figures.read): the
 * sessions not cancelled starting in the period (inter and intra), their
 * planned places, the places held (enrolled, confirmed) and the filling
 * rate over the sessions with a capacity. Two queries for the four.
 */
final class ApiSessionFigures
{
    public static function register(): void
    {
        ApiFigures::register('sessions.a_venir', 'Sessions à venir', 'nombre', fn ($from, $to, $das) => ['valeur' => self::compute($from, $to, $das)['sessions']]);
        ApiFigures::register('sessions.places_prevues', 'Places prévues', 'nombre', fn ($from, $to, $das) => ['valeur' => self::compute($from, $to, $das)['places']]);
        ApiFigures::register('sessions.inscrits', 'Inscrits', 'nombre', fn ($from, $to, $das) => ['valeur' => self::compute($from, $to, $das)['enrolled']]);
        ApiFigures::register('sessions.taux_remplissage', 'Taux de remplissage', 'pourcent', fn ($from, $to, $das) => ['valeur' => self::compute($from, $to, $das)['rate']]);
    }

    /** @return array{sessions: int, places: int, enrolled: int, rate: float|null} */
    public static function compute(CarbonImmutable $from, CarbonImmutable $to, ?string $dasId): array
    {
        return once(function () use ($from, $to, $dasId): array {
            $sessions = TrainingSession::query()
                ->where('status', '<>', SessionStatus::Cancelled->value)
                ->whereBetween('starts_on', [$from->toDateString(), $to->toDateString()])
                ->when($dasId !== null, fn ($q) => $q->where('das_id', $dasId));
            $totals = (clone $sessions)->toBase()->selectRaw('count(*) as n, coalesce(sum(capacity), 0) as places')->first();
            $held = Enrolment::query()
                ->whereIn('status', EnrolmentStatus::values(EnrolmentStatus::HOLDING_A_PLACE))
                ->joinSub((clone $sessions)->select(['id', 'capacity']), 's', 's.id', '=', 'enrolments.training_session_id')
                ->toBase()->selectRaw('count(*) as n, count(*) filter (where s.capacity is not null) as with_capacity')->first();
            $places = (int) ($totals->places ?? 0);

            return [
                'sessions' => (int) ($totals->n ?? 0),
                'places' => $places,
                'enrolled' => (int) ($held->n ?? 0),
                'rate' => $places === 0 ? null : round(((int) ($held->with_capacity ?? 0)) * 100 / $places, 1),
            ];
        });
    }
}
