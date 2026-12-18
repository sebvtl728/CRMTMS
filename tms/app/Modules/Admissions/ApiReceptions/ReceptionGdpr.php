<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Modules\Api\Public\ApiKeyFacts;

/**
 * The receptions linked to a person once validated (person_id): repointed
 * by a merge, unlinked and stripped of their reason by the anonymisation,
 * listed by the RGPD export (date, kind, key, status; the received data are
 * already erased).
 */
final class ReceptionGdpr
{
    public static function merge(string $type, string $keepId, string $dropId): void
    {
        if ($type === 'person') {
            ApiReception::query()->where('person_id', $dropId)->update(['person_id' => $keepId]);
        }
    }

    /** @param  list<string>  $personIds */
    public static function anonymise(array $personIds): void
    {
        if ($personIds !== []) {
            ApiReception::query()->whereIn('person_id', $personIds)->update(['person_id' => null, 'discard_reason' => null, 'data' => null]);
        }
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function export(string $personId): array
    {
        $rows = ApiReception::query()->where('person_id', $personId)->orderBy('received_at')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $keys = ApiKeyFacts::of($rows->pluck('api_key_id')->unique()->values()->all());

        return ['receptions_api' => $rows->map(fn (ApiReception $r): array => [
            'recue_le' => $r->received_at->timezone('Europe/Paris')->format('d/m/Y H:i'),
            'type' => $r->kind === ApiReception::CANDIDATURE ? 'Candidature' : 'Liste de stagiaires',
            'cle' => $keys[$r->api_key_id]['name'] ?? '—',
            'statut' => match ($r->status) {
                ApiReception::VALIDATED => 'Validée',
                ApiReception::DISCARDED => 'Écartée',
                default => 'À vérifier',
            },
        ])->values()->all()];
    }
}
