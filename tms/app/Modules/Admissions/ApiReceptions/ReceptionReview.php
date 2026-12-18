<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Admissions\InfoMeetings\EntryReview;
use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Support\PersonComparison;
use App\Modules\Api\Public\ApiKeyFacts;
use App\Modules\Api\Public\ApiSettings;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Activities;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Crm\Public\UserDas;
use App\Modules\Sessions\Public\SessionLookup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The review of what the external API received (same steps as the records
 * of an information meeting): a pending reception becomes a CRM person (new,
 * or a similar one completed) and a candidature « Identifié » with the
 * training, the target session, the origin set on the API screen and the
 * key's prescriber; or it is discarded. The received data are erased once
 * reviewed.
 */
final class ReceptionReview
{
    public const SESSION_GONE = 'Session annulée : non reprise.';

    public function __construct(
        private readonly Trainees $trainees,
        private readonly CandidatureWriter $candidatures,
    ) {}

    /**
     * The receptions $user may review: by the DAS of their training
     * (« Tout » only for a reception without training).
     *
     * @param  Builder<ApiReception>  $query
     * @return Builder<ApiReception>
     */
    public static function visible(Builder $query, User $user): Builder
    {
        return match (Scopes::of($user, Permissions::API_RECEPTIONS_REVIEW)) {
            null, AccessScope::Trainer => $query->whereRaw('false'),
            AccessScope::All => $query,
            AccessScope::Own, AccessScope::Das => $query->whereIn($query->getModel()->qualifyColumn('das_id'), UserDas::ids($user)),
        };
    }

    public static function allows(User $user, ApiReception $reception): bool
    {
        return self::visible(ApiReception::query()->whereKey($reception->id), $user)->exists();
    }

    /**
     * @return array{entry: array<string, mixed>, similar: list<array<string, mixed>>, differences: list<array{field: string, label: string, crm: string, entry: string}>, can_update_person: bool}
     */
    public function preview(ApiReception $reception, ?string $personId, User $by): array
    {
        $data = self::pendingData($reception);
        $similar = $this->trainees->similar($data);
        $differences = [];
        $canUpdate = false;
        if ($personId !== null && in_array($personId, array_column($similar, 'id'), true) && $this->trainees->mayView($personId, $by)) {
            $differences = PersonComparison::differences($this->trainees->comparable($personId) ?? [], $data);
            $canUpdate = $this->trainees->mayUpdate($personId, $by);
        }

        return ['entry' => $data, 'similar' => $similar, 'differences' => $differences, 'can_update_person' => $canUpdate];
    }

    /**
     * @param  array{person_id?: string|null, replace?: list<string>}  $choice
     * @return array{reception: ApiReception, notes: list<string>}
     */
    public function validate(ApiReception $reception, array $choice, User $by): array
    {
        return DB::transaction(function () use ($reception, $choice, $by): array {
            $locked = self::lock($reception);
            /** @var array<string, mixed> $data */
            $data = $locked->data ?? [];
            $training = $locked->training_id === null ? null : app(Trainings::class)->find($locked->training_id);
            $dasId = $training !== null && $training->is_active ? self::activeItem($training->das_id) : null;
            $notes = [];
            $personId = $choice['person_id'] ?? null;

            if ($personId === null) {
                $personId = $this->trainees->create([
                    ...array_intersect_key($data, PersonComparison::LABELS),
                    'is_individual' => true,
                    'das_ids' => array_filter([$dasId]),
                    'confirm_duplicate' => true,
                ]);
            } else {
                if (! in_array($personId, array_column($this->trainees->similar($data), 'id'), true)) {
                    throw ValidationException::withMessages(['person_id' => 'Choisissez une des personnes semblables.']);
                }
                $replace = array_values(array_intersect($choice['replace'] ?? [], array_keys(PersonComparison::LABELS)));
                if ($this->trainees->complete($personId, $data, $replace, $by)) {
                    if ($dasId !== null) {
                        $this->trainees->addDas($personId, $dasId);
                    }
                } else {
                    $notes[] = 'Fiche de la personne non modifiée : vous n\'avez pas le droit de la modifier.';
                }
            }

            $candidatureId = null;
            if ($training === null || ! $training->is_active) {
                if ($locked->training_id !== null) {
                    $notes[] = EntryReview::TRAINING_GONE;
                }
            } else {
                $sessionId = $locked->training_session_id;
                if ($sessionId !== null) {
                    $session = SessionLookup::many([$sessionId])[$sessionId] ?? null;
                    if ($session === null || $session['status'] === 'cancelled' || $session['training_id'] !== $training->id) {
                        $sessionId = null;
                        $notes[] = self::SESSION_GONE;
                    }
                }
                $prescriber = ApiKeyFacts::of([$locked->api_key_id])[$locked->api_key_id]['prescriber_organisation_id'] ?? null;
                $prescriber = $prescriber !== null && app(Fiches::class)->organisation($prescriber) !== null ? $prescriber : null;
                $reference = $locked->batch_ref ?? $locked->external_ref;
                $candidatureId = $this->candidatures->create([
                    'person_id' => $personId,
                    'training_id' => $training->id,
                    'target_session_id' => $sessionId,
                    'origin_id' => self::activeItem(ApiSettings::originId()),
                    'prescriber_organisation_id' => $prescriber,
                    'prescription_number' => $prescriber !== null && $reference !== null ? mb_substr($reference, 0, 50) : null,
                    'responsible_user_id' => $by->id,
                ], $by)->id;
            }

            // The candidate's free message survives the erasure of the data as a note on the CRM person.
            $message = is_string($data['message'] ?? null) ? trim($data['message']) : '';
            if ($message !== '') {
                $keyName = ApiKeyFacts::of([$locked->api_key_id])[$locked->api_key_id]['name'] ?? 'clé révoquée';
                Activities::recordNote($personId, $by->id, "Message reçu par l'API ({$keyName})", $message);
            }

            $locked->forceFill([
                'status' => ApiReception::VALIDATED,
                'person_id' => $personId,
                'candidature_id' => $candidatureId,
                'reviewed_by' => $by->id,
                'reviewed_at' => CarbonImmutable::now(),
                'data' => null,
            ])->save();

            return ['reception' => $locked, 'notes' => $notes];
        });
    }

    public function discard(ApiReception $reception, ?string $reason, User $by): ApiReception
    {
        $reason = $reason !== null ? trim($reason) : null;
        if ($reason !== null && mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => 'Le motif est trop long.']);
        }

        return DB::transaction(function () use ($reception, $reason, $by): ApiReception {
            $locked = self::lock($reception);
            $locked->forceFill([
                'status' => ApiReception::DISCARDED,
                'discard_reason' => $reason === '' ? null : $reason,
                'reviewed_by' => $by->id,
                'reviewed_at' => CarbonImmutable::now(),
                'data' => null,
            ])->save();

            return $locked;
        });
    }

    /** Validates, as new people, the pending receptions $by sees that resemble nobody (one list or all); returns how many. */
    public function validateAllWithoutSimilar(?string $batchId, User $by): int
    {
        $count = 0;
        $query = self::visible(ApiReception::query(), $by)->where('status', ApiReception::PENDING)
            ->when($batchId !== null, fn ($q) => $q->where('batch_id', $batchId))->orderBy('received_at')->orderBy('id');
        foreach ($query->get() as $reception) {
            if ($this->trainees->similar($reception->data ?? []) !== []) {
                continue;
            }
            try {
                $this->validate($reception, ['person_id' => null], $by);
                $count++;
            } catch (ValidationException|UserFacingHttpException) {
                // Left for a review one by one.
            }
        }

        return $count;
    }

    private static function lock(ApiReception $reception): ApiReception
    {
        $locked = ApiReception::query()->lockForUpdate()->findOrFail($reception->id);
        if ($locked->status !== ApiReception::PENDING) {
            throw new UserFacingHttpException(409, EntryReview::NOT_PENDING);
        }

        return $locked;
    }

    /** @return array<string, mixed> */
    private static function pendingData(ApiReception $reception): array
    {
        if ($reception->status !== ApiReception::PENDING) {
            throw new UserFacingHttpException(409, EntryReview::NOT_PENDING);
        }

        return $reception->data ?? [];
    }

    private static function activeItem(?string $itemId): ?string
    {
        return $itemId !== null && ReferenceItem::query()->whereKey($itemId)->where('is_active', true)->exists() ? $itemId : null;
    }
}
