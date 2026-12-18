<?php

namespace App\Modules\Sessions\Public;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Sessions\Amounts;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Fundings\FundingStatus;
use App\Modules\Sessions\Fundings\FundingWriter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What a funder tells of a funding (an OPCO's agreement read by its API),
 * written through FundingWriter: the dossier's lock, its validation and the
 * invoicing's guards (BillingGuards) apply as for a change typed by hand.
 */
final class FundingUpdates
{
    /**
     * @param  array{agreement_number?: string, amount_cents?: int, agreed?: true, pays_directly?: true}  $changes
     *
     * @throws ValidationException
     * @throws UserFacingHttpException 409 a cancelled dossier
     */
    public static function apply(string $fundingId, array $changes): void
    {
        $funding = Funding::query()->findOrFail($fundingId);
        $data = [];
        if (isset($changes['agreement_number'])) {
            $data['agreement_number'] = $changes['agreement_number'];
        }
        if (isset($changes['amount_cents'])) {
            $data['amount'] = str_replace('.', ',', Amounts::decimal($changes['amount_cents']));
        }
        if (($changes['agreed'] ?? false) === true) {
            $data['status'] = FundingStatus::Agreed->value;
            $data['agreed_on'] = $funding->agreed_on?->toDateString() ?? Dossier::today()->toDateString();
        }
        if (($changes['pays_directly'] ?? false) === true) {
            $data['pays_directly'] = true;
        }
        if ($data !== []) {
            app(FundingWriter::class)->update($funding, $data);
        }
    }

    /**
     * @param  list<string>  $fundingIds
     * @return array<string, array{dossier_id: string, funder_organisation_id: ?string, status: string, amount_cents: int, agreement_number: ?string, pays_directly: bool}>
     */
    public static function of(array $fundingIds): array
    {
        $ids = array_values(array_unique(array_filter($fundingIds, fn (string $id) => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        return Funding::query()->whereKey($ids)->get()->mapWithKeys(fn (Funding $f) => [(string) $f->id => [
            'dossier_id' => (string) $f->dossier_id,
            'funder_organisation_id' => $f->funder_organisation_id,
            'status' => $f->status->value,
            'amount_cents' => Amounts::cents((string) $f->amount),
            'agreement_number' => $f->agreement_number,
            'pays_directly' => (bool) $f->pays_directly,
        ]])->all();
    }
}
