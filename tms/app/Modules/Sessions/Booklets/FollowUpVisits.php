<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The company visits of an apprentice (date, points discussed, trainer),
 * typed by the trainer on his booklet, then signed on site on his screen by
 * the tutor of the contract and, when present, the apprentice (drawing,
 * name frozen; « zéro papier »): a signed visit no longer changes nor goes.
 * Deleted softly. Access is the caller's (BookletAccess); a visit of another
 * parcours is not found.
 */
final class FollowUpVisits
{
    public const NOT_FOUND = 'Visite introuvable.';

    public const TUTOR = 'tutor';

    public const TRAINEE = 'trainee';

    public const SIGNED = 'Une visite signée ne se modifie plus.';

    public const ALREADY_SIGNED = 'Cette signature est déjà recueillie.';

    /**
     * Oldest first.
     *
     * @return list<array{id: string, visited_on: string, points: string, trainer_user_id: ?string, trainer: ?string, signed: bool, tutor: ?array{at: string, name: ?string, drawing: ?string}, trainee: ?array{at: string, name: ?string, drawing: ?string}}>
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
            'signed' => $v->isSigned(),
            self::TUTOR => self::signature($v, self::TUTOR),
            self::TRAINEE => self::signature($v, self::TRAINEE),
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
        $valid = self::validated($data, $by);
        DB::transaction(function () use ($dossierId, $personId, $visitId, $valid, $by): void {
            $visit = self::unsigned($dossierId, $personId, $visitId);
            $visit->update([...$valid, 'updated_by' => $by->id]);
        });
    }

    public static function delete(string $dossierId, string $personId, string $visitId, User $by): void
    {
        DB::transaction(function () use ($dossierId, $personId, $visitId, $by): void {
            $visit = self::unsigned($dossierId, $personId, $visitId);
            $visit->forceFill(['updated_by' => $by->id])->save();
            $visit->delete();
        });
    }

    /**
     * The signature on site of the tutor of the contract (his name frozen
     * with his fiche) or of the apprentice, drawn on the trainer's screen
     * ($png checked by SignatureDrawing); 409 once that part is signed, or
     * without a tutor in the contract.
     */
    public static function sign(string $dossierId, string $personId, string $visitId, string $signer, string $png, User $by): void
    {
        if (! in_array($signer, [self::TUTOR, self::TRAINEE], true)) {
            throw new UserFacingHttpException(404, 'Signataire inconnu.');
        }
        $path = TenantStorage::path('booklet_signatures', 'visit-'.Str::uuid7()->toString().'.png');
        try {
            DB::transaction(function () use ($dossierId, $personId, $visitId, $signer, $png, $path, $by): void {
                $visit = self::find($dossierId, $personId, $visitId, lock: true);
                if ($visit->{$signer.'_signed_at'} !== null) {
                    throw new UserFacingHttpException(409, self::ALREADY_SIGNED);
                }
                $tutor = Paperwork::alternance($dossierId)['tutor_person_id'] ?? null;
                $who = $signer === self::TRAINEE ? $personId : (is_string($tutor) ? $tutor : null);
                if ($who === null) {
                    throw new UserFacingHttpException(409, FollowUpLinks::NO_CONTRACT_TUTOR);
                }
                Storage::disk(TenantStorage::DISK)->put($path, $png);
                $visit->forceFill([
                    $signer.'_signed_at' => CarbonImmutable::now(),
                    $signer.'_signature_path' => $path,
                    $signer.'_signer_name' => app(Fiches::class)->personLabels([$who])[$who]['label'] ?? null,
                    ...($signer === self::TUTOR ? ['tutor_person_id' => $who] : []),
                    'updated_by' => $by->id,
                ])->save();
            });
        } catch (\Throwable $e) {
            Storage::disk(TenantStorage::DISK)->delete($path);

            throw $e;
        }
    }

    /** The visit locked, unsigned; 409 once signed. */
    private static function unsigned(string $dossierId, string $personId, string $visitId): FollowUpVisit
    {
        $visit = self::find($dossierId, $personId, $visitId, lock: true);
        if ($visit->isSigned()) {
            throw new UserFacingHttpException(409, self::SIGNED);
        }

        return $visit;
    }

    /**
     * @return array{at: string, name: ?string, drawing: ?string}|null
     */
    private static function signature(FollowUpVisit $visit, string $signer): ?array
    {
        $at = $visit->{$signer.'_signed_at'};

        return $at === null ? null : [
            'at' => $at->setTimezone('Europe/Paris')->format('d/m/Y à H:i'),
            'name' => $visit->{$signer.'_signer_name'},
            'drawing' => $visit->{$signer.'_signature_path'},
        ];
    }

    private static function find(string $dossierId, string $personId, string $visitId, bool $lock = false): FollowUpVisit
    {
        $visit = Str::isUuid($visitId) ? FollowUpVisit::query()->whereKey($visitId)
            ->where('dossier_id', $dossierId)->where('person_id', $personId)->when($lock, fn ($q) => $q->lockForUpdate())->first() : null;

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
