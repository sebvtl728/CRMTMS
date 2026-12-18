<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiError;
use App\Modules\Api\Public\ApiResult;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the external API receives into Admissions (functions
 * candidatures.receive and trainee_lists.receive): checked all or nothing,
 * stored encrypted and pending (ApiReception); nobody is created before a
 * manager validates. A reference already received answers the first
 * reception again (idempotence).
 */
final class ReceptionIntake
{
    private const INVALID = 'Les données envoyées sont invalides.';

    public static function handleCandidature(Request $request, ApiCaller $caller): ApiResult
    {
        return self::candidature($request->json()->all(), $caller);
    }

    public static function handleTraineeList(Request $request, ApiCaller $caller): ApiResult
    {
        if (str_contains(strtolower((string) $request->header('Content-Type')), 'text/csv')) {
            return self::traineeList($request->query(), TraineeListCsv::parse($request->getContent()), $caller, true);
        }
        $input = $request->json()->all();
        $rows = $input['stagiaires'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw ApiError::of(422, 'donnees_invalides', self::INVALID, ['stagiaires' => 'La liste des stagiaires est obligatoire.']);
        }

        return self::traineeList($input, $rows, $caller);
    }

    /** @param  array<string, mixed>  $input */
    public static function candidature(array $input, ApiCaller $caller): ApiResult
    {
        $errors = ReceptionPayload::errors($input);
        if (($input['consentement'] ?? null) !== true) {
            $errors['consentement'] = 'Le consentement du candidat est obligatoire (true).';
        }
        [$trainingId, $sessionId, $dasId] = self::training($input, false, $errors);
        if ($errors !== []) {
            throw ApiError::of(422, 'donnees_invalides', self::INVALID, $errors);
        }

        $reference = ReceptionPayload::reference($input);
        if ($reference !== null && ($known = self::knownCandidature($caller, $reference)) !== null) {
            return self::answer($known, 200);
        }
        try {
            $reception = ApiReception::query()->create([
                'kind' => ApiReception::CANDIDATURE, 'api_key_id' => $caller->keyId, 'external_ref' => $reference,
                'training_id' => $trainingId, 'training_session_id' => $sessionId, 'das_id' => $dasId, 'data' => ReceptionPayload::person($input),
                'status' => ApiReception::PENDING, 'consent_at' => now(), 'received_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // The same reference sent twice at once: the first one won.
            return self::answer(self::knownCandidature($caller, (string) $reference) ?? throw ApiError::of(409, 'reference_deja_recue', 'Cette référence a déjà été reçue.'), 200);
        }

        return self::answer($reception, 201);
    }

    /**
     * @param  array<string, mixed>  $meta  formation_id|formation_code, session_id, reference
     * @param  list<mixed>  $rows
     */
    public static function traineeList(array $meta, array $rows, ApiCaller $caller, bool $csv = false): ApiResult
    {
        if (count($rows) > TraineeListCsv::MAX_ROWS) {
            throw ApiError::of(422, 'trop_de_lignes', 'Au plus '.TraineeListCsv::MAX_ROWS.' stagiaires par envoi.');
        }
        $errors = [];
        if ($rows === []) {
            $errors['stagiaires'] = 'La liste des stagiaires est vide.';
        }
        [$trainingId, $sessionId, $dasId] = self::training($meta, true, $errors);
        $batchRef = is_string($meta['reference'] ?? null) && trim($meta['reference']) !== '' ? trim($meta['reference']) : null;
        if ($batchRef !== null && mb_strlen($batchRef) > 100) {
            $errors['reference'] = 'La référence de la liste est trop longue (100 caractères au plus).';
        }
        foreach ($rows as $i => $row) {
            $prefix = $csv ? 'ligne '.($row['_line'] ?? $i + 2).'.' : "stagiaires.$i.";
            $errors = [...$errors, ...(is_array($row) ? ReceptionPayload::errors($row, $prefix) : [rtrim($prefix, '.') => 'Ligne invalide.'])];
        }
        if ($errors !== []) {
            throw ApiError::of(422, 'donnees_invalides', self::INVALID, $errors);
        }

        $store = function () use ($rows, $caller, $trainingId, $sessionId, $dasId, $batchRef): ApiResult {
            if ($batchRef !== null && ($replay = self::replay($caller, $batchRef, $rows)) !== null) {
                return $replay;
            }
            $batchId = (string) Str::uuid7();
            DB::transaction(function () use ($rows, $caller, $trainingId, $sessionId, $dasId, $batchRef, $batchId): void {
                foreach ($rows as $row) {
                    ApiReception::query()->create([
                        'kind' => ApiReception::TRAINEE_LIST, 'batch_id' => $batchId, 'batch_ref' => $batchRef,
                        'api_key_id' => $caller->keyId, 'external_ref' => ReceptionPayload::reference($row),
                        'training_id' => $trainingId, 'training_session_id' => $sessionId, 'das_id' => $dasId, 'data' => ReceptionPayload::person($row),
                        // The consent is the sending tool's (agreement with the funder): no field per line.
                        'status' => ApiReception::PENDING, 'consent_at' => now(), 'received_at' => now(),
                    ]);
                }
            });

            return ApiResult::ok(['lot' => $batchId, 'recus' => count($rows), 'deja_recus' => 0], count($rows), 201);
        };
        if ($batchRef === null) {
            return $store();
        }

        return Cache::lock('tenant:'.app(TenantContext::class)->id().":api-batch:{$caller->keyId}:".sha1($batchRef), 10)->block(5, $store);
    }

    /**
     * The training (formation_id or formation_code, active) and the session
     * (of this training, not cancelled); errors under « formation » and
     * « session ». Without a training, a session gives its own.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $errors
     * @return array{0: ?string, 1: ?string, 2: ?string} training, session, the training's DAS
     */
    private static function training(array $input, bool $required, array &$errors): array
    {
        $id = is_string($input['formation_id'] ?? null) && $input['formation_id'] !== '' ? $input['formation_id'] : null;
        $code = is_string($input['formation_code'] ?? null) && trim($input['formation_code']) !== '' ? trim($input['formation_code']) : null;
        $sessionId = is_string($input['session_id'] ?? null) && $input['session_id'] !== '' ? $input['session_id'] : null;
        $session = $sessionId === null ? null : (SessionLookup::many([$sessionId])[$sessionId] ?? null);

        $trainings = app(Trainings::class);
        $training = $id !== null ? $trainings->find($id) : ($code !== null ? $trainings->findByCode($code) : null);
        if (($id !== null || $code !== null) && ($training === null || ! $training->is_active)) {
            $errors['formation'] = 'Formation inconnue ou inactive.';

            return [null, null, null];
        }
        if ($training === null && $session !== null) {
            $training = $trainings->find($session['training_id']);
            if ($training !== null && ! $training->is_active) {
                $errors['formation'] = 'Formation inconnue ou inactive.';

                return [null, null, null];
            }
        }
        if ($sessionId !== null && ($session === null || $session['status'] === 'cancelled' || $session['training_id'] !== $training?->id)) {
            $errors['session'] = 'Session inconnue, annulée ou d’une autre formation.';
        }
        if ($training === null && $required) {
            $errors['formation'] = 'Indiquez la formation (formation_id ou formation_code).';
        }

        return [$training?->id, $sessionId !== null && ! isset($errors['session']) ? $sessionId : null, $training?->das_id];
    }

    private static function knownCandidature(ApiCaller $caller, string $reference): ?ApiReception
    {
        return ApiReception::query()->where('api_key_id', $caller->keyId)->where('kind', ApiReception::CANDIDATURE)
            ->where('external_ref', $reference)->first();
    }

    /**
     * The list $batchRef already received by this key: the same lines (count,
     * references or names) answer it again; other lines are refused.
     *
     * @param  list<mixed>  $rows
     */
    private static function replay(ApiCaller $caller, string $batchRef, array $rows): ?ApiResult
    {
        $known = ApiReception::query()->where('api_key_id', $caller->keyId)->where('kind', ApiReception::TRAINEE_LIST)
            ->where('batch_ref', $batchRef)->orderBy('id')->get();
        if ($known->isEmpty()) {
            return null;
        }
        $signature = fn (?string $ref, array $person): string => $ref ?? mb_strtolower(($person['last_name'] ?? '').'|'.($person['first_name'] ?? ''));
        $before = $known->map(fn (ApiReception $r) => $signature($r->external_ref, $r->data ?? []))->sort()->values()->all();
        $now = collect($rows)->map(fn (array $row) => $signature(ReceptionPayload::reference($row), ReceptionPayload::person($row)))->sort()->values()->all();
        if ($before !== $now) {
            throw ApiError::of(409, 'reference_deja_recue', 'Cette référence de liste a déjà été reçue avec d’autres stagiaires.');
        }

        return ApiResult::ok(['lot' => $known->first()->batch_id, 'recus' => 0, 'deja_recus' => $known->count()], 0);
    }

    private static function answer(ApiReception $reception, int $status): ApiResult
    {
        return ApiResult::ok(['id' => $reception->id, 'statut' => ApiReception::API_STATUS[$reception->status]], $status === 201 ? 1 : 0, $status);
    }
}
