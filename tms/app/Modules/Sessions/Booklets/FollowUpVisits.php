<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The company visits of an apprentice (date, points discussed, trainer),
 * typed by the trainer on his booklet; deleted softly. Access is the
 * caller's (BookletAccess); a visit of another parcours is not found.
 */
final class FollowUpVisits
{
    public const NOT_FOUND = 'Visite introuvable.';

    /**
     * Oldest first.
     *
     * @return list<array{id: string, visited_on: string, points: string, trainer_user_id: ?string, trainer: ?string}>
     */
    public static function list(string $dossierId, string $personId): array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return [];
        }
        $visits = FollowUpVisit::query()->where('dossier_id', $dossierId)->where('person_id', $personId)
            ->orderBy('visited_on')->orderBy('created_at')->orderBy('id')->get();
        $names = User::query()->whereIn('id', $visits->pluck('trainer_user_id')->filter()->unique()->values()->all())->pluck('name', 'id');

        return $visits->map(fn (FollowUpVisit $v) => [
            'id' => $v->id,
            'visited_on' => $v->visited_on->toDateString(),
            'points' => (string) $v->points,
            'trainer_user_id' => $v->trainer_user_id,
            'trainer' => $v->trainer_user_id === null ? null : ($names[$v->trainer_user_id] ?? null),
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data  visited_on, points, trainer_user_id (default: the author)
     *
     * @throws ValidationException
     */
    public static function create(string $dossierId, string $personId, array $data, User $by): FollowUpVisit
    {
        return FollowUpVisit::query()->create([
            ...self::validated($data, $by),
            'dossier_id' => $dossierId, 'person_id' => $personId, 'created_by' => $by->id, 'updated_by' => $by->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function update(string $dossierId, string $personId, string $visitId, array $data, User $by): void
    {
        $visit = self::find($dossierId, $personId, $visitId);
        $visit->update([...self::validated($data, $by), 'updated_by' => $by->id]);
    }

    public static function delete(string $dossierId, string $personId, string $visitId, User $by): void
    {
        $visit = self::find($dossierId, $personId, $visitId);
        $visit->forceFill(['updated_by' => $by->id])->save();
        $visit->delete();
    }

    private static function find(string $dossierId, string $personId, string $visitId): FollowUpVisit
    {
        $visit = Str::isUuid($visitId) ? FollowUpVisit::query()->whereKey($visitId)
            ->where('dossier_id', $dossierId)->where('person_id', $personId)->first() : null;

        return $visit ?? throw new UserFacingHttpException(404, self::NOT_FOUND);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{visited_on: string, points: string, trainer_user_id: string}
     *
     * @throws ValidationException
     */
    private static function validated(array $data, User $by): array
    {
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $valid = Validator::make($data, [
            'visited_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'points' => ['required', 'string', 'max:'.FollowUpVisit::MAX_POINTS],
            'trainer_user_id' => ['nullable', 'uuid'],
        ], [
            'visited_on.required' => 'Indiquez la date de la visite.',
            'visited_on.date_format' => 'Date invalide.',
            'visited_on.before_or_equal' => 'La date ne peut pas être dans le futur.',
            'points.required' => 'Indiquez les points abordés.',
            'points.max' => '3 000 caractères au plus.',
            'trainer_user_id.uuid' => 'Formateur inconnu.',
        ])->validate();

        $trainer = $valid['trainer_user_id'] ?? null;
        if ($trainer !== null && ! User::query()->whereKey($trainer)->exists()) {
            throw ValidationException::withMessages(['trainer_user_id' => 'Formateur inconnu.']);
        }

        return ['visited_on' => $valid['visited_on'], 'points' => trim((string) $valid['points']), 'trainer_user_id' => $trainer ?? $by->id];
    }
}
