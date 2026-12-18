<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiResult;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Resources\Room;
use App\Modules\Sessions\Sessions\SessionKind;
use App\Modules\Sessions\Sessions\SessionLocation;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The upcoming sessions as the external API serves them (function
 * sessions.read): inter sessions only (an intra or individual one names a
 * customer), planned or confirmed, starting today (Paris) or later. The
 * enrolled count is the places held (enrolled, confirmed), as the
 * enrolment refusal of a full session counts them. Queries independent of
 * the number of sessions.
 */
final class ApiSessions
{
    public const PER_PAGE = 50;

    public static function handle(Request $request, ApiCaller $caller): ApiResult
    {
        $data = $request->validate([
            'formation' => ['nullable', 'uuid'],
            'das' => ['nullable', 'uuid'],
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:du'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [], ['du' => 'du', 'au' => 'au']);
        $list = self::upcoming($data, (int) ($data['page'] ?? 1));

        return ApiResult::ok($list, count($list['sessions']));
    }

    /**
     * @param  array{formation?: ?string, das?: ?string, du?: ?string, au?: ?string}  $filters
     * @return array{sessions: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    public static function upcoming(array $filters, int $page): array
    {
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $from = isset($filters['du']) && $filters['du'] > $today ? $filters['du'] : $today;
        $query = TrainingSession::query()
            ->where('kind', SessionKind::Inter->value)
            ->whereIn('status', [SessionStatus::Planned->value, SessionStatus::Confirmed->value])
            ->where('starts_on', '>=', $from)
            ->when(isset($filters['au']), fn ($q) => $q->where('starts_on', '<=', $filters['au']))
            ->when(isset($filters['formation']), fn ($q) => $q->where('training_id', $filters['formation']))
            ->when(isset($filters['das']), fn ($q) => $q->where('das_id', $filters['das']));
        $total = (clone $query)->count();
        $page = max(1, $page);
        $sessions = $query->orderBy('starts_on')->orderBy('title')->orderBy('number')->forPage($page, self::PER_PAGE)->get();

        $ids = $sessions->pluck('id')->all();
        $taken = $ids === [] ? collect() : Enrolment::query()->whereIn('training_session_id', $ids)
            ->whereIn('status', EnrolmentStatus::values(EnrolmentStatus::HOLDING_A_PLACE))
            ->toBase()->selectRaw('training_session_id, count(*) as taken')->groupBy('training_session_id')
            ->pluck('taken', 'training_session_id');
        $trainings = app(Trainings::class)->findMany($sessions->pluck('training_id')->unique()->values()->all());
        $modalities = ReferenceItem::query()->withTrashed()->whereKey($sessions->pluck('modality_id')->unique()->values()->all())->pluck('label', 'id')->all();
        $rooms = Room::query()->whereKey($sessions->pluck('room_id')->filter()->unique()->values()->all())->pluck('address', 'id')->all();

        return [
            'sessions' => $sessions->map(function (TrainingSession $s) use ($taken, $trainings, $modalities, $rooms): array {
                $enrolled = (int) ($taken[$s->id] ?? 0);

                return [
                    'id' => $s->id,
                    'formation_id' => $s->training_id,
                    'intitule' => $s->title ?? ($trainings[$s->training_id]->title ?? null),
                    'debut' => $s->starts_on->toDateString(),
                    'fin' => $s->ends_on->toDateString(),
                    'heures_prevues' => $s->planned_hours === null ? null : (fmod((float) $s->planned_hours, 1.0) === 0.0 ? (int) $s->planned_hours : round((float) $s->planned_hours, 2)),
                    'lieu' => self::place($s, $rooms),
                    'modalite' => $modalities[$s->modality_id] ?? null,
                    'statut' => $s->status === SessionStatus::Confirmed ? 'confirmee' : 'prevue',
                    'capacite' => $s->capacity,
                    'inscrits' => $enrolled,
                    'places_libres' => $s->capacity === null ? null : max(0, $s->capacity - $enrolled),
                ];
            })->values()->all(),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'total' => $total,
        ];
    }

    /**
     * The free address, the address of our room, « Dans nos locaux » or
     * « Distanciel »; never a customer's premises nor a remote link.
     *
     * @param  array<string, string|null>  $rooms
     */
    private static function place(TrainingSession $s, array $rooms): ?string
    {
        return match (SessionLocation::tryFrom($s->location_kind)) {
            SessionLocation::Address => $s->location_text,
            SessionLocation::Company => ($s->room_id !== null ? ($rooms[$s->room_id] ?? null) : null) ?: SessionLocation::Company->label(),
            SessionLocation::Remote => SessionLocation::Remote->label(),
            default => null,
        };
    }
}
