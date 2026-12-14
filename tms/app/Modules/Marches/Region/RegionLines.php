<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\Geo\Countries;
use App\Modules\Core\Identity\Nir;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Sessions\Public\Prescriptions;
use App\Modules\Sessions\Public\SessionLookup;

/**
 * The 58 values of each line of the Région trainee import, and the checks of
 * the platform on them (RegionLineCheck), for the enrolments of Région lots:
 * read in a fixed number of queries whatever the number of trainees. Read
 * only (no form is opened); completed_at of the forms whose state changed is
 * written in one or two grouped updates.
 *
 * @phpstan-type RegionLine array{enrolment_id: string, lot_id: string, commitment_id: string, dossier_id: string, person_id: string, name: string, form_id: ?string, values: array<int, string>, errors: list<array{column: int, code: ?string, message: string}>, complete: bool, exported_at: ?string}
 */
final class RegionLines
{
    /**
     * @param  list<string>  $lotIds
     * @return list<RegionLine>
     */
    public static function forLots(array $lotIds): array
    {
        $enrolments = [];
        foreach (RegionEnrolments::forLots($lotIds) as $byEnrolment) {
            foreach ($byEnrolment as $e) {
                $enrolments[] = $e;
            }
        }

        return self::lines($enrolments);
    }

    /** @return list<RegionLine> */
    public static function forDossier(string $dossierId): array
    {
        return self::lines(RegionEnrolments::ofDossier($dossierId));
    }

    /**
     * @param  list<array{enrolment_id: string, lot_id: string, commitment_id: string, dossier_id: string, session_id: string, person_id: string, status: string}>  $enrolments
     * @return list<RegionLine>
     */
    private static function lines(array $enrolments): array
    {
        if ($enrolments === []) {
            return [];
        }
        $enrolmentIds = array_values(array_unique(array_column($enrolments, 'enrolment_id')));
        $personIds = array_values(array_unique(array_column($enrolments, 'person_id')));

        $lots = CommitmentLot::query()->join('public_commitments', 'public_commitments.id', '=', 'commitment_lots.commitment_id')
            ->whereIn('commitment_lots.id', array_values(array_unique(array_column($enrolments, 'lot_id'))))
            ->get(['commitment_lots.id', 'commitment_lots.position', 'commitment_lots.region_agora', 'commitment_lots.region_contract_number',
                'commitment_lots.region_general_objective_id', 'commitment_lots.region_remuneration_open', 'public_commitments.reference'])
            ->keyBy('id');
        $actions = [];
        foreach (CommitmentSessionLink::query()->whereIn('lot_id', $lots->keys()->all())->get(['lot_id', 'training_session_id', 'region_action_number']) as $link) {
            $actions[$link->lot_id.'|'.$link->training_session_id] = (string) $link->region_action_number;
        }
        $forms = RegionEntryForm::query()->whereIn('enrolment_id', $enrolmentIds)->get()->keyBy('enrolment_id');
        $identities = app(Trainees::class)->identities($personIds);
        $labels = app(Fiches::class)->personLabels($personIds);
        $sessions = SessionLookup::many(array_values(array_unique(array_column($enrolments, 'session_id'))));
        $prescriptions = Prescriptions::forEnrolments($enrolmentIds);
        $codes = app(PrescriberCodes::class)->forOrganisations(array_values(array_unique(array_column($prescriptions, 'prescriber_id'))));

        $itemIds = [...$lots->pluck('region_general_objective_id')->all(), ...array_column($codes, 'prescriber_type_id')];
        foreach ($forms as $form) {
            foreach (array_keys(RegionEntryForm::LISTS) as $column) {
                $itemIds[] = $form->getAttribute($column);
            }
        }
        $keys = ReferenceItem::withTrashed()->whereKey(array_values(array_unique(array_filter($itemIds))))->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [(string) $i->id => (string) ($i->meta['region_key'] ?? RegionKeys::UNKEYED)])->all();
        $key = fn (mixed $id): string => $id === null ? '' : ($keys[(string) $id] ?? RegionKeys::UNKEYED);

        $rows = [];
        foreach ($enrolments as $e) {
            $lot = $lots->get($e['lot_id']);
            $identity = $identities[$e['person_id']] ?? null;
            if ($lot === null || $identity === null) {
                continue; // anonymised person
            }
            $form = $forms->get($e['enrolment_id']);
            $prescription = $prescriptions[$e['enrolment_id']] ?? null;
            $code = $prescription === null ? null : ($codes[$prescription['prescriber_id']] ?? null);
            $values = self::values($lot, $actions[$e['lot_id'].'|'.$e['session_id']] ?? '', $identity, $form, $prescription !== null, $code, $key);
            $rows[] = ['e' => $e, 'form' => $form, 'values' => $values, 'lot' => $lot, 'starts_on' => $sessions[$e['session_id']]['starts_on'] ?? null,
                'name' => $labels[$e['person_id']]['label'] ?? trim($identity['last_name'].' '.($identity['first_name'] ?? ''))];
        }

        $known = InseeCommunes::known(array_values(array_filter(array_map(
            fn (array $r) => $r['values'][17] !== '' && $r['values'][20] !== '' && $r['values'][18] !== '' ? [$r['values'][17], $r['values'][20], $r['values'][18]] : null,
            $rows,
        ))));

        $lines = [];
        $nowComplete = [];
        $nowIncomplete = [];
        foreach ($rows as $r) {
            $v = $r['values'];
            $errors = RegionLineCheck::check($v, [
                'agora' => (bool) $r['lot']->region_agora,
                'remuneration_open' => (bool) $r['lot']->region_remuneration_open,
                'action_starts_on' => $r['starts_on'],
                'commune_known' => isset($known["{$v[17]}|{$v[20]}|{$v[18]}"]),
            ]);
            $complete = $errors === [] && $r['form'] !== null;
            /** @var RegionEntryForm|null $form */
            $form = $r['form'];
            if ($form !== null && $complete !== ($form->completed_at !== null)) {
                if ($complete) {
                    $nowComplete[] = $form->id;
                } else {
                    $nowIncomplete[] = $form->id;
                }
            }
            $e = $r['e'];
            $lines[] = [
                'enrolment_id' => $e['enrolment_id'],
                'lot_id' => $e['lot_id'],
                'commitment_id' => $e['commitment_id'],
                'dossier_id' => $e['dossier_id'],
                'person_id' => $e['person_id'],
                'name' => $r['name'],
                'form_id' => $form?->id,
                'values' => $v,
                'errors' => $errors,
                'complete' => $complete,
                'exported_at' => $form?->exported_at?->toIso8601String(),
                '_sort' => [(int) $r['lot']->position, (string) $r['lot']->id],
            ];
        }
        if ($nowComplete !== []) {
            RegionEntryForm::query()->whereKey($nowComplete)->update(['completed_at' => now()]);
        }
        if ($nowIncomplete !== []) {
            RegionEntryForm::query()->whereKey($nowIncomplete)->update(['completed_at' => null]);
        }

        usort($lines, fn (array $a, array $b) => [$a['_sort'], mb_strtolower($a['name'])] <=> [$b['_sort'], mb_strtolower($b['name'])]);

        return array_map(function (array $line): array {
            unset($line['_sort']);

            return $line;
        }, $lines);
    }

    /**
     * @param  array<string, ?string>  $identity
     * @param  array{prescriber_type_id: string, department: ?string, region_key: ?string}|null  $code
     * @param  \Closure(mixed): string  $key
     * @return array<int, string>
     */
    private static function values(CommitmentLot $lot, string $action, array $identity, ?RegionEntryForm $form, bool $prescribed, ?array $code, \Closure $key): array
    {
        $v = array_fill(1, 58, '');
        $s = fn (mixed $value): string => $value === null ? '' : trim((string) $value);
        $bool = fn (?bool $value): string => $value === null ? '' : ($value ? 'O' : 'N');

        $v[1] = $s($lot->region_contract_number) !== '' ? $s($lot->region_contract_number) : $s($lot->getAttribute('reference'));
        $v[2] = $s($action);
        $nir = Nir::parse($identity['nir'] ?? null);
        $v[3] = $nir ?? '';
        $v[4] = $nir === null ? '' : Nir::key($nir);
        $civility = $identity['civility'] ?? null;
        $v[5] = $civility === null ? '' : (RegionKeys::CIVILITY[$civility] ?? RegionKeys::UNKEYED);
        $v[6] = $s($identity['last_name'] ?? null);
        $v[7] = $s($identity['birth_name'] ?? null) !== '' ? $s($identity['birth_name']) : $v[6];
        $v[8] = $s($identity['first_name'] ?? null);
        $v[9] = $s($identity['birth_date'] ?? null);
        $v[10] = ($identity['nationality'] ?? null) === null ? '' : Countries::nationalityKey((string) $identity['nationality']);
        $v[21] = self::phone($identity['mobile'] ?? null);
        $v[22] = self::phone($identity['phone'] ?? null);
        $v[23] = $s($identity['email'] ?? null);
        if ($prescribed) {
            $v[25] = $code === null ? '' : $key($code['prescriber_type_id']);
            $v[26] = $s($code['department'] ?? null);
            $v[27] = $s($code['region_key'] ?? null);
        } else {
            [$v[25], $v[26]] = [RegionKeys::NO_PRESCRIBER_TYPE, RegionKeys::NO_PRESCRIBER_DEPARTMENT];
        }
        $v[28] = $key($form->general_objective_id ?? $lot->region_general_objective_id);
        $birthCountry = $identity['birth_country'] ?? null;
        $v[56] = $s($birthCountry);
        $v[57] = $birthCountry !== null && $birthCountry !== Countries::FRANCE ? '' : $s($identity['birth_insee_code'] ?? null);

        if ($form === null) {
            return $v;
        }
        foreach ([11 => 'street_number', 14 => 'street_label', 15 => 'address_complement', 16 => 'address_mention', 17 => 'postal_code', 18 => 'city',
            19 => 'cedex', 20 => 'insee_code', 24 => 'other_info', 32 => 'france_travail_regional_id', 33 => 'france_travail_national_id', 34 => 'ale_code',
            43 => 'last_class_year', 46 => 'certification_year', 47 => 'last_job_title', 50 => 'contract_end_year'] as $column => $attribute) {
            $v[$column] = $s($form->getAttribute($attribute));
        }
        foreach ([12 => 'street_extension_id', 13 => 'street_type_id', 29 => 'professional_situation_id', 39 => 'boe_id', 41 => 'school_level_id',
            42 => 'last_class_id', 44 => 'certification_id', 45 => 'certification_level_id', 48 => 'socio_category_id', 49 => 'contract_type_id',
            51 => 'contract_duration_id', 52 => 'professional_domain_id', 53 => 'public_category_id', 55 => 'remuneration_type_id', 58 => 'social_protection_id'] as $column => $attribute) {
            $v[$column] = $key($form->getAttribute($attribute));
        }
        foreach ([30 => 'france_travail_registered', 35 => 'are_beneficiary', 36 => 'other_allowance_beneficiary', 37 => 'rsa_beneficiary',
            38 => 'aah_beneficiary', 40 => 'recent_school_leaver', 54 => 'remunerated'] as $column => $attribute) {
            $v[$column] = $bool($form->getAttribute($attribute));
        }
        $v[31] = $form->france_travail_registered_on?->toDateString() ?? '';

        return $v;
    }

    /** « +33612345678 » → « 0612345678 »; any other value as stored. */
    private static function phone(?string $phone): string
    {
        $phone = trim((string) $phone);

        return preg_match('/^\+33(\d{9})$/', $phone, $m) === 1 ? '0'.$m[1] : $phone;
    }
}
