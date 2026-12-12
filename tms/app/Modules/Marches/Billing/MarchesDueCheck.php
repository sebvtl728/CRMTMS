<?php

namespace App\Modules\Marches\Billing;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Marches\Commitments\CommitmentMember;
use App\Modules\Marches\Commitments\PublicCommitment;

/**
 * What Marches checks when a commitment invoice is validated (registered in
 * Finance\Public\CommitmentDueCheck): under the lock of the commitment, the
 * quantities of its lines are still due (another invoice validated since
 * may have settled them: 409, the draft to recompute), and a line naming a
 * co-contractor names a member of the grouping, CAP being its lead.
 */
final class MarchesDueCheck
{
    public const SETTLED = 'Ces quantités viennent d\'être facturées par une autre facture. Recalculez le brouillon.';

    public const NOT_MEMBER = 'Ce co-traitant n\'est pas membre du groupement de ce marché.';

    /** @param  array{id: string, commitment_id: string, period_to: ?string, lines: list<array{match_key: ?string, match_quantity: ?int, cotraitant_id: ?string}>}  $draft */
    public static function check(array $draft): void
    {
        $commitment = PublicCommitment::query()->lockForUpdate()->find($draft['commitment_id']);
        if ($commitment === null) {
            throw new UserFacingHttpException(409, 'Cet engagement n\'existe plus.');
        }
        $lines = collect($draft['lines']);

        $wanted = [];
        foreach ($lines as $line) {
            if ($line['match_key'] !== null) {
                $wanted[$line['match_key']] = ($wanted[$line['match_key']] ?? 0) + (int) $line['match_quantity'];
            }
        }
        if ($wanted !== []) {
            $month = $draft['period_to'] === null ? null : substr($draft['period_to'], 0, 7);
            $due = [];
            foreach (BillableQuantities::forCommitment($commitment, $month)['lots'] as $rows) {
                foreach ($rows as $row) {
                    $due[$row['match_key']] = $row['due_quantity'];
                }
            }
            foreach ($wanted as $key => $quantity) {
                if ($quantity > ($due[$key] ?? 0)) {
                    throw new UserFacingHttpException(409, self::SETTLED);
                }
            }
        }

        $partners = $lines->pluck('cotraitant_id')->filter()->unique()->values()->all();
        if ($partners !== []) {
            $role = $commitment->own_role_id === null ? null : data_get(ReferenceItem::withTrashed()->whereKey($commitment->own_role_id)->value('meta'), 'role');
            $members = CommitmentMember::query()->where('commitment_id', $commitment->id)->pluck('organisation_id')->all();
            if ($role !== 'lead' || array_diff($partners, $members) !== []) {
                throw new UserFacingHttpException(409, self::NOT_MEMBER);
            }
        }
    }
}
