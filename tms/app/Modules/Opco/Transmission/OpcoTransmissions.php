<?php

namespace App\Modules\Opco\Transmission;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Opco\Data\InvoiceLinePayload;
use App\Modules\Connectors\Opco\Data\InvoicePayload;
use App\Modules\Connectors\Opco\OpcoFailed;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoRights;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Hands a validated instalment invoice over to the OPCO (POST /v1/factures,
 * its archived PDF): one transmission per invoice, never by e-mail. A
 * credit note of a transmitted invoice is not sent (the API takes none): it
 * is flagged for a correction on the OPCO's portal.
 */
final class OpcoTransmissions
{
    public const NO_IBAN = 'Indiquez l\'IBAN de la société dans Administration › Sociétés.';

    public const CREDIT_NOTE = 'Avoir émis sur cette facture : régularisez sur le portail de l\'OPCO.';

    /**
     * Listener of Finance\Public\ValidatedInvoices.
     *
     * @param  array{id: string, kind: string, dossier_id: ?string, funding_id: ?string, draft_key: ?string, corrected_invoice_id: ?string}  $piece
     */
    public static function onValidated(array $piece): void
    {
        if ($piece['kind'] !== 'invoice') {
            if ($piece['corrected_invoice_id'] !== null) {
                OpcoInvoiceTransmission::query()->where('invoice_id', $piece['corrected_invoice_id'])->update(['opco_comment' => self::CREDIT_NOTE]);
            }

            return;
        }
        if (preg_match('/^opco:([0-9a-f-]{36}):(\d+)$/', (string) $piece['draft_key'], $m) !== 1) {
            return;
        }
        if (OpcoInvoiceTransmission::query()->where('invoice_id', $piece['id'])->exists()) {
            return;
        }
        try {
            $t = OpcoInvoiceTransmission::query()->create([
                'invoice_id' => $piece['id'], 'opco_dossier_id' => $m[1], 'instalment_numero' => (int) $m[2], 'status' => OpcoInvoiceTransmission::PENDING,
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }
        TransmitOpcoInvoice::dispatch($t->id);
    }

    /** The invoice as the OPCO takes it, from the frozen invoice and the instalment. */
    public static function payload(OpcoInvoiceTransmission $t): InvoicePayload
    {
        $invoice = InstalmentInvoices::frozen($t->invoice_id) ?? throw new OpcoFailed('La facture n\'est plus validée : rien n\'a été transmis.');
        $d = OpcoDossier::query()->findOrFail($t->opco_dossier_id);
        $i = OpcoInstalment::query()->where('opco_dossier_id', $d->id)->where('numero', $t->instalment_numero)->first()
            ?? throw new OpcoFailed('Cette échéance n\'existe plus à l\'OPCO : rien n\'a été transmis.');
        $iban = Company::withTrashed()->find($invoice['company_id'])?->iban;
        if (! is_string($iban) || $iban === '') {
            throw new OpcoFailed(self::NO_IBAN, configuration: true);
        }
        $lines = array_map(fn (array $l) => new InvoiceLinePayload(
            (string) ($d->numero_externe ?? $d->numero_interne), (string) $d->numero_deca, $i->numero, $i->codification,
            (string) preg_replace('/^opco:/', '', (string) $l['match_key']), 1, $l['total_ht_cents'],
        ), $invoice['lines']);

        return new InvoicePayload(
            $invoice['number'],
            CarbonImmutable::parse($invoice['issued_on'], 'Europe/Paris')->startOfDay()->toIso8601String(),
            $invoice['total_ttc_cents'],
            (string) $i->siret_cfa,
            $iban,
            $lines,
        );
    }

    /** Sends again a transmission the OPCO refused (failed only). */
    public function retry(User $by, OpcoInvoiceTransmission $t): void
    {
        $dossierId = OpcoDossier::query()->whereKey($t->opco_dossier_id)->value('dossier_id');
        if (! is_string($dossierId) || ! Paperwork::allows($by, OpcoRights::DOSSIERS_VIEW, $dossierId)) {
            throw new NotFoundHttpException;
        }
        if (! Paperwork::allows($by, OpcoRights::INVOICES_MANAGE, $dossierId)) {
            throw new UserFacingHttpException(403, 'Vous ne pouvez pas facturer ce dossier.');
        }
        if ($t->status !== OpcoInvoiceTransmission::FAILED && ! $t->isStuck()) {
            throw new UserFacingHttpException(409, 'Cette facture n\'est pas en échec de transmission.');
        }
        $t->update(['status' => OpcoInvoiceTransmission::PENDING, 'error' => null]);
        TransmitOpcoInvoice::dispatch($t->id);
    }
}
