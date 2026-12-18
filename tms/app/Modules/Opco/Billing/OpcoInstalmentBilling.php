<?php

namespace App\Modules\Opco\Billing;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Core\Companies\CompanyEstablishments;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\InstalmentInvoices;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoRights;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bills an opened instalment of a linked OPCO dossier as a dossier invoice
 * of Finance (InstalmentInvoices): the OPCO's amounts, the establishment
 * whose SIRET the OPCO gives as issuer. Checked again at validation.
 */
final class OpcoInstalmentBilling
{
    public const PEDAGOGY = 'opco:PEDAGOGIE';

    public const RQTH = 'opco:MAJORATION_RQTH';

    public const NOT_OPEN = 'Cette échéance n\'est pas à facturer.';

    public const VAT_CHANGES = 'La TVA de l\'organisme changerait le montant donné par l\'OPCO : vérifiez le régime de TVA de la société.';

    public const AMOUNT_CHANGED = 'Le montant de l\'échéance a changé à l\'OPCO : supprimez ce brouillon et recréez-le.';

    public const GONE = 'Cette échéance n\'existe plus à l\'OPCO : supprimez ce brouillon.';

    public const BILLED_ELSEWHERE = 'Cette échéance a été facturée hors Octopus (portail de l\'OPCO) : supprimez ce brouillon.';

    public const ALREADY_INVOICED = 'Une facture Octopus existe déjà pour cette échéance.';

    /** Where the instalment stands (InstalmentStatus), read now. */
    public static function status(OpcoInstalment $i): string
    {
        $d = $i->dossier()->firstOrFail();
        $invoice = $d->funding_id === null ? null : (InstalmentInvoices::invoiced([$d->funding_id])[$d->funding_id][OpcoInstalment::draftKey($d->id, $i->numero)] ?? null);
        $transmission = $invoice === null ? null : OpcoInvoiceTransmission::query()->where('invoice_id', $invoice['invoice_id'])->first(['status', 'etat']);

        return InstalmentStatus::of(
            ['opens_on' => $i->opens_on?->toDateString(), 'paid_cents' => $i->paid_cents, 'pending_cents' => $i->pending_cents, 'portal_billed_at' => $i->portal_billed_at],
            self::switchOn($d),
            CarbonImmutable::now('Europe/Paris')->toDateString(),
            $invoice,
            $transmission === null ? null : ['status' => $transmission->status, 'etat' => $transmission->etat],
        );
    }

    /** The switch date of the dossier's configuration (no configuration: nothing is ever proposed). */
    public static function switchOn(OpcoDossier $d): string
    {
        $c = ConnectorConfig::query()->find($d->connector_config_id);
        $on = $c?->settings['switch_on'] ?? null;

        return is_string($on) && $on !== '' ? $on : '9999-12-31';
    }

    /**
     * The lines of the invoice: « Pédagogie » (total less the RQTH
     * increase, the OPCO's pedagogy share being sometimes zero), then
     * « Majoration RQTH » when there is one.
     *
     * @param  array{label: string, siret: string, address: ?string}  $issuer
     * @return list<array{label: string, description: ?string, unit_price_cents: int, match_key: string}>
     */
    public static function lines(OpcoDossier $d, OpcoInstalment $i, array $issuer): array
    {
        $deca = $d->numero_deca === null ? '' : " (DECA {$d->numero_deca})";
        $period = $i->starts_on !== null && $i->ends_on !== null ? ' du '.$i->starts_on->format('d/m/Y').' au '.$i->ends_on->format('d/m/Y') : '';
        $lines = [[
            'label' => 'Pédagogie',
            'description' => 'Dossier OPCO '.($d->numero_externe ?? $d->numero_interne)."{$deca}, échéance {$i->numero}{$period} — Établissement {$issuer['label']}, SIRET {$issuer['siret']}",
            'unit_price_cents' => $i->total_cents - $i->rqth_cents,
            'match_key' => self::PEDAGOGY,
        ]];
        if ($i->rqth_cents > 0) {
            $lines[] = ['label' => 'Majoration RQTH', 'description' => null, 'unit_price_cents' => $i->rqth_cents, 'match_key' => self::RQTH];
        }

        return $lines;
    }

    /**
     * The draft of an opened instalment ($by null: the synchronisation).
     *
     * @return array{id: string, url: string}
     */
    public function draft(?User $by, OpcoInstalment $i): array
    {
        $d = $i->dossier()->firstOrFail();
        if ($d->funding_id === null || $d->dossier_id === null || self::status($i) !== InstalmentStatus::OPEN) {
            throw ValidationException::withMessages(['instalment' => self::NOT_OPEN]);
        }
        $issuer = self::issuer($d, $i) ?? throw ValidationException::withMessages(['instalment' => self::unknownSiret($i)]);
        $key = OpcoInstalment::draftKey($d->id, $i->numero);

        return DB::transaction(function () use ($by, $d, $i, $issuer, $key): array {
            $draft = app(InstalmentInvoices::class)->draft($by, [
                'dossier_id' => $d->dossier_id, 'funding_id' => $d->funding_id, 'draft_key' => $key,
                'period_from' => $i->starts_on?->toDateString(), 'period_to' => $i->ends_on?->toDateString(),
            ], self::lines($d, $i, $issuer));
            $ttc = InstalmentInvoices::invoiced([(string) $d->funding_id])[(string) $d->funding_id][$key]['total_ttc_cents'] ?? null;
            if ($ttc !== $i->total_cents) {
                throw ValidationException::withMessages(['instalment' => self::VAT_CHANGES]);
            }

            return $draft;
        });
    }

    /** The synchronisation drafts an opened instalment once: a draft the user deleted is never made again. */
    public function autoDraft(OpcoInstalment $i): void
    {
        if ($i->auto_drafted_at !== null || self::status($i) !== InstalmentStatus::OPEN) {
            return;
        }
        try {
            $this->draft(null, $i);
            $i->update(['auto_drafted_at' => CarbonImmutable::now()]);
        } catch (ValidationException|UserFacingHttpException $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            $i->dossier()->update(['last_error' => "Échéance {$i->numero} : ".($message ?? 'brouillon impossible.')]);
        }
    }

    public function markPortal(User $by, OpcoInstalment $i, bool $on): void
    {
        $d = $i->dossier()->firstOrFail();
        if ($d->dossier_id === null || ! Paperwork::allows($by, OpcoRights::INVOICES_MANAGE, $d->dossier_id)) {
            throw new UserFacingHttpException(403, 'Vous ne pouvez pas facturer ce dossier.');
        }
        if ($on && $d->funding_id !== null && isset(InstalmentInvoices::invoiced([$d->funding_id])[$d->funding_id][OpcoInstalment::draftKey($d->id, $i->numero)])) {
            throw ValidationException::withMessages(['instalment' => self::ALREADY_INVOICED]);
        }
        $i->update(['portal_billed_at' => $on ? CarbonImmutable::now() : null]);
    }

    /**
     * At the validation of an instalment draft (InstalmentDueCheck): the
     * instalment still exists with the same amounts and a known issuer.
     *
     * @param  array{id: string, dossier_id: string, funding_id: string, draft_key: string, total_ttc_cents: int, lines: list<array{match_key: ?string, total_ht_cents: int}>}  $draft
     */
    public static function check(array $draft): void
    {
        if (preg_match('/^opco:([0-9a-f-]{36}):(\d+)$/', $draft['draft_key'], $m) !== 1) {
            return;
        }
        $i = OpcoInstalment::query()->where('opco_dossier_id', $m[1])->where('numero', (int) $m[2])->first();
        $d = $i?->dossier()->first();
        if ($i === null || $d === null || $d->funding_id !== $draft['funding_id']) {
            throw new UserFacingHttpException(409, self::GONE);
        }
        $issuer = self::issuer($d, $i) ?? throw new UserFacingHttpException(409, self::unknownSiret($i));
        $expected = array_map(fn (array $l) => [$l['match_key'], $l['unit_price_cents']], self::lines($d, $i, $issuer));
        $actual = array_map(fn (array $l) => [$l['match_key'], $l['total_ht_cents']], $draft['lines']);
        if ($expected !== $actual || $draft['total_ttc_cents'] !== $i->total_cents) {
            throw new UserFacingHttpException(409, self::AMOUNT_CHANGED);
        }
        // Billed on the portal since the draft (no Octopus invoice of this key is transmitted yet).
        if ($i->portal_billed_at !== null || $i->paid_cents > 0 || $i->pending_cents > 0
            || ($i->opens_on !== null && $i->opens_on->toDateString() < self::switchOn($d))) {
            throw new UserFacingHttpException(409, self::BILLED_ELSEWHERE);
        }
    }

    /** @return array{label: string, siret: string, address: ?string}|null */
    private static function issuer(OpcoDossier $d, OpcoInstalment $i): ?array
    {
        $company = $d->dossier_id === null ? null : (Billing::dossier($d->dossier_id)['company_id'] ?? null);

        return is_string($company) && $i->siret_cfa !== null ? CompanyEstablishments::issuer($company, $i->siret_cfa) : null;
    }

    private static function unknownSiret(OpcoInstalment $i): string
    {
        return 'SIRET '.($i->siret_cfa ?? '(absent)').' inconnu : ajoutez l\'établissement dans Administration › Sociétés';
    }
}
