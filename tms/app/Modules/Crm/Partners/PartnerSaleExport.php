<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Exports\ExportCell;
use Brick\Math\BigDecimal;
use App\Modules\Core\Exports\ExportResource;
use App\Modules\Core\Users\User;
use Illuminate\Database\Eloquent\Model;

/** Excel export of CRM › Partenaires › Mouvements (no notes: free text may describe a person). */
final class PartnerSaleExport implements ExportResource
{
    public function fileName(): string
    {
        return 'mouvements-partenaires';
    }

    public function sheetName(): string
    {
        return 'Mouvements partenaires';
    }

    public function columns(): array
    {
        return [
            'performed_on' => 'Date', 'direction' => 'Sens', 'invoiced_by' => 'Facturé par', 'partner' => 'Partenaire',
            'client' => 'Client', 'label' => 'Formation', 'das' => 'DAS', 'quantity' => 'Quantité', 'unit' => 'Unité',
            'sale' => 'Prix de vente HT (€)', 'share' => 'Part du partenaire HT (€)', 'fees' => 'Frais HT (€)',
            'margin' => 'Marge (€)', 'actual' => 'Marge réelle', 'markup_rate' => 'Taux de marque (%)',
            'margin_rate' => 'Taux de marge (%)', 'reference' => 'N° facture partenaire', 'responsible' => 'Responsable',
        ];
    }

    public function defaults(): array
    {
        return array_keys($this->columns());
    }

    public function with(User $user): array
    {
        return PartnerSaleListQuery::WITH;
    }

    public function value(Model $model, string $column): string|ExportCell|null
    {
        assert($model instanceof PartnerSale);
        $row = PartnerSaleListQuery::row($model);
        $euros = fn (int $cents): ?ExportCell => ExportCell::amount((string) BigDecimal::ofUnscaledValue($cents, 2));

        return match ($column) {
            'performed_on' => ExportCell::date($model->performed_on),
            'direction' => $model->direction === PartnerOffer::RESALE ? 'Revente' : 'Sous-traitance',
            'invoiced_by' => $model->invoiced_by === PartnerOffer::PARTNER ? 'Le partenaire' : "L'organisme",
            'quantity' => ExportCell::decimal((string) $model->quantity),
            'sale' => $euros($row['sale_cents']),
            'share' => $euros($row['share_cents']),
            'fees' => $euros($row['fees_cents']),
            'margin' => $euros($row['margin_cents']),
            'actual' => $row['actual'] ? 'Oui' : 'Non',
            'markup_rate' => $row['markup_rate'],
            'margin_rate' => $row['margin_rate'],
            'reference' => $model->actual_reference,
            default => $row[$column] ?? null,
        };
    }
}
