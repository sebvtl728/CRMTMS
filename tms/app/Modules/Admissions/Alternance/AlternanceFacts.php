<?php

namespace App\Modules\Admissions\Alternance;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Permissions;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * The alternance contract of a dossier, for the paperwork of the other
 * modules (Sessions\Public\Paperwork::registerAlternance): the contract of
 * the candidature (out of the trash) whose dossier it is, with the legal
 * representative of the candidature.
 */
final class AlternanceFacts
{
    /**
     * @return array{contract_type: string, starts_on: string, ends_on: string, apprentice_person_id: string, employer_organisation_id: string, tutor_person_id: ?string, employer_signer_person_id: ?string, opco_organisation_id: ?string, rncp_code: ?string, training_id: ?string, legal_first_name: ?string, legal_last_name: ?string, legal_email: ?string, url: string, url_permission: string}|null
     */
    public static function forDossier(string $dossierId): ?array
    {
        if (! Str::isUuid($dossierId)) {
            return null;
        }
        $candidature = Candidature::query()->where('dossier_id', $dossierId)->orderByDesc('created_at')->first();
        $contract = $candidature === null ? null : AlternanceContract::query()->where('candidature_id', $candidature->id)->first();

        return $candidature === null || $contract === null ? null : self::of($candidature, $contract);
    }

    /**
     * The contract of each dossier, as forDossier() tells it (the most
     * recent candidature of the dossier, with a contract), in two queries.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, array<string, mixed>> dossier id => contract
     */
    public static function forDossiers(array $dossierIds): array
    {
        $ids = array_values(array_filter($dossierIds, fn (string $id) => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }
        $latest = Candidature::query()->whereIn('dossier_id', $ids)->orderBy('created_at')->get()->keyBy('dossier_id');
        $contracts = AlternanceContract::query()->whereIn('candidature_id', $latest->pluck('id')->all())->get()->keyBy('candidature_id');
        $out = [];
        foreach ($latest as $dossierId => $candidature) {
            $contract = $contracts->get($candidature->id);
            if ($contract !== null) {
                $out[(string) $dossierId] = self::of($candidature, $contract);
            }
        }

        return $out;
    }

    /**
     * The apprentice of the contract of each dossier, as forDossier() tells
     * it (the most recent candidature of the dossier, with a contract), in
     * two queries.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, string> dossier id => person id
     */
    public static function apprentices(array $dossierIds): array
    {
        $ids = array_values(array_filter($dossierIds, fn (string $id) => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }
        $latest = Candidature::query()->whereIn('dossier_id', $ids)->orderBy('created_at')->get(['id', 'dossier_id', 'person_id'])->keyBy('dossier_id');
        $withContract = array_flip(AlternanceContract::query()->whereIn('candidature_id', $latest->pluck('id')->all())->pluck('candidature_id')->all());

        return $latest->filter(fn (Candidature $c) => isset($withContract[$c->id]))->map(fn (Candidature $c) => $c->person_id)->all();
    }

    /**
     * The dossiers whose contract (as forDossier() tells it: the most
     * recent candidature of the dossier) covers at least one day from $from
     * to $to, with the apprentice of each, in three queries.
     *
     * @return array<string, string> dossier id => person id
     */
    public static function covering(string $from, string $to): array
    {
        $covering = Candidature::query()->whereNotNull('dossier_id')
            ->whereIn('id', AlternanceContract::query()->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)->select('candidature_id'))
            ->pluck('dossier_id')->unique()->values()->all();
        if ($covering === []) {
            return [];
        }
        $latest = Candidature::query()->whereIn('dossier_id', $covering)->orderBy('created_at')->get(['id', 'dossier_id', 'person_id'])->keyBy('dossier_id');
        $kept = array_flip(AlternanceContract::query()->whereIn('candidature_id', $latest->pluck('id')->all())
            ->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)->pluck('candidature_id')->all());

        return $latest->filter(fn (Candidature $c) => isset($kept[$c->id]))->map(fn (Candidature $c) => $c->person_id)->all();
    }

    /**
     * Ids of the dossiers of a candidature (out of the trash) with a
     * contract, as a subquery.
     */
    public static function dossierIds(): QueryBuilder
    {
        return Candidature::query()->whereNotNull('dossier_id')
            ->whereIn('id', AlternanceContract::query()->select('candidature_id'))->select('dossier_id')->toBase();
    }

    /** The (dossier_id, person_id, training_id) of the candidatures (out of the trash) with a dossier and a contract, as a subquery. */
    public static function parcours(): QueryBuilder
    {
        return Candidature::query()->whereNotNull('dossier_id')
            ->whereIn('id', AlternanceContract::query()->select('candidature_id'))->select('dossier_id', 'person_id', 'training_id')->toBase();
    }

    /**
     * @return array{contract_type: string, starts_on: string, ends_on: string, apprentice_person_id: string, employer_organisation_id: string, tutor_person_id: ?string, employer_signer_person_id: ?string, opco_organisation_id: ?string, rncp_code: ?string, training_id: ?string, legal_first_name: ?string, legal_last_name: ?string, legal_email: ?string, url: string, url_permission: string}
     */
    public static function of(Candidature $candidature, AlternanceContract $contract): array
    {
        return [
            'contract_type' => $contract->contract_type->value,
            'starts_on' => $contract->starts_on->toDateString(),
            'ends_on' => $contract->ends_on->toDateString(),
            'apprentice_person_id' => $candidature->person_id,
            'employer_organisation_id' => $contract->employer_organisation_id,
            'tutor_person_id' => $contract->tutor_person_id,
            'employer_signer_person_id' => $contract->employer_signer_person_id,
            'opco_organisation_id' => $contract->opco_organisation_id,
            'rncp_code' => $candidature->rncp_code,
            'training_id' => $candidature->training_id,
            // The legal representative of the candidature (not a person of the CRM): he signs the
            // company pages of the follow-up booklet of a minor apprentice.
            ...self::legal($candidature),
            // Where the contract and the legal representative are typed, and the right that opens it.
            'url' => route('admissions.candidatures.show', $candidature, false),
            'url_permission' => Permissions::CANDIDATURES_VIEW,
        ];
    }

    /**
     * The legal representative of each candidate of these dossiers, contract or not.
     *
     * @param  list<string>  $dossierIds
     * @return array<string, array<string, array{legal_first_name: ?string, legal_last_name: ?string, legal_email: ?string, url: string, url_permission: string}>> dossier id => person id => facts
     */
    public static function legalRepresentatives(array $dossierIds): array
    {
        $out = [];
        // The last candidature of a person in the dossier wins.
        foreach (Candidature::query()->whereIn('dossier_id', $dossierIds)->orderBy('created_at')->get() as $c) {
            $out[(string) $c->dossier_id][$c->person_id] = [...self::legal($c), 'url' => route('admissions.candidatures.show', $c, false), 'url_permission' => Permissions::CANDIDATURES_VIEW];
        }

        return $out;
    }

    /**
     * @return array{legal_first_name: ?string, legal_last_name: ?string, legal_email: ?string}
     */
    private static function legal(Candidature $candidature): array
    {
        $legal = is_array($candidature->legal_representative) ? $candidature->legal_representative : [];
        $value = fn (string $key): ?string => is_string($legal[$key] ?? null) && trim($legal[$key]) !== '' ? trim($legal[$key]) : null;

        return ['legal_first_name' => $value('first_name'), 'legal_last_name' => $value('last_name'), 'legal_email' => $value('email')];
    }
}
