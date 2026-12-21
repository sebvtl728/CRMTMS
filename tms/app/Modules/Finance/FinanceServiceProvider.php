<?php

namespace App\Modules\Finance;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Companies\PrefixUsage;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Finance\Demo\FinanceDemo;
use App\Modules\Finance\Funders\FunderProfile;
use App\Modules\Finance\Funders\FunderProfiles;
use App\Modules\Finance\Invoices\FinanceMailTemplates;
use App\Modules\Finance\Invoices\FreeInvoices;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceAnonymisation;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceSending;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Payments\Payment;
use App\Modules\Finance\Payments\PaymentAllocation;
use App\Modules\Finance\Payments\PaymentAnonymisation;
use App\Modules\Finance\Payouts\CotraitantPayout;
use App\Modules\Finance\Plans\BillingBlock;
use App\Modules\Finance\Plans\BillingPlan;
use App\Modules\Finance\Plans\BillingPlans;
use App\Modules\Finance\Public\InvoicedRevenue;
use App\Modules\Finance\Reminders\ReminderPause;
use App\Modules\Finance\Settings\FinanceSettings;
use App\Modules\Finance\Todo\FinanceTodo;
use App\Modules\Sessions\Public\BillingGuards;
use App\Modules\Sessions\Public\DossierBlocks;
use App\Modules\Sessions\Public\FunderDefaults;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Module Finance (0.9): invoices and credit notes of the dossiers. It reads
 * Sessions through Sessions\Public only (Billing, DossierBlocks,
 * BillingGuards, DossierStates) and the CRM through Crm\Public; no module
 * depends on it (registries of theirs).
 */
class FinanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // In register(): the catalogue must be complete before
        // AccessServiceProvider::boot() defines one gate per permission.
        foreach (Permissions::GROUPS as $group => $permissions) {
            CorePermissions::registerModule(
                'finance.'.explode('.', $permissions[0])[1],
                $permissions,
                fn (Role $role): array => array_values(array_intersect(Permissions::defaultsFor($role), $permissions)),
                Permissions::labels(),
                $group,
                array_values(array_intersect(Permissions::scoped(), $permissions)),
                screen: ScreenModule::Finances,
                requires: Permissions::requires(),
            );
        }

        MorphAliases::register([
            BillingPlan::MORPH_ALIAS => BillingPlan::class,
            FinanceSettings::MORPH_ALIAS => FinanceSettings::class,
            Invoice::MORPH_ALIAS => Invoice::class,
            InvoiceLine::MORPH_ALIAS => InvoiceLine::class,
            InvoiceSending::MORPH_ALIAS => InvoiceSending::class,
            Payment::MORPH_ALIAS => Payment::class,
            PaymentAllocation::MORPH_ALIAS => PaymentAllocation::class,
            CotraitantPayout::MORPH_ALIAS => CotraitantPayout::class,
            ReminderPause::MORPH_ALIAS => ReminderPause::class,
            FunderProfile::MORPH_ALIAS => FunderProfile::class,
        ]);

        FinanceMailTemplates::register();

        $this->app->singleton(BillingPlans::class);
    }

    public function boot(): void
    {
        // Demo data of the sandbox (tms:demo:seed): bills a dossier of Sessions' contributor.
        DemoData::register('finance', FinanceDemo::seed(...), ['core', 'sessions']);
        foreach (self::guideSections() as $section) {
            UserGuide::register($section);
        }
        FinanceTodo::register();
        // « CA facturé »: card of the CRM dashboards and column of the revenue page.
        InvoicedRevenue::register();
        // A payment method in use is never deleted.
        ReferenceUsage::register(ReferenceList::PaymentMethod, 'payments', 'method_id');

        // A new funding takes « pays directly » from its funder's billing rules (Finance › Financeurs).
        FunderDefaults::register('finance.funders', fn (?array $ids) => FunderProfiles::fundingDefaults($ids));

        // « Facturation » block of the dossier page.
        DossierBlocks::register('finance.billing', fn (string $dossierId, User $viewer) => BillingBlock::for($dossierId, $viewer), 30);

        // A validated invoice freezes who pays directly, the issuing company and the contractor until it is
        // fully credited, and always keeps the dossier out of the trash; an invoiced funding keeps its funder.
        $hasInvoices = fn (string $dossierId): ?string => app(BillingPlans::class)->isLocked($dossierId) ? BillingPlans::HAS_INVOICES : null;
        $frozen = fn (string $dossierId): ?string => app(BillingPlans::class)->isFrozen($dossierId) ? BillingPlans::HAS_INVOICES : null;
        BillingGuards::register(BillingGuards::FUNDING_LOCKED, 'finance.invoices', $frozen);
        BillingGuards::register(BillingGuards::DOSSIER_TRASHABLE, 'finance.invoices', $hasInvoices);
        BillingGuards::register(BillingGuards::PARTIES_LOCKED, 'finance.invoices', $frozen);
        BillingGuards::register(BillingGuards::FUNDER_LOCKED, 'finance.invoices', fn (string $fundingId): ?string => Invoice::query()
            ->where('funding_id', $fundingId)->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))->exists() ? BillingPlans::HAS_INVOICES : null);

        // A prefix that numbered invoices never numbers credit notes of the company, nor the reverse.
        PrefixUsage::register('finance.invoices', fn (string $companyId, string $kind, string $prefix): bool => Invoice::query()
            ->where('company_id', $companyId)->where('kind', $kind)->whereNotNull('number')->where('number', 'like', $prefix.'-%')->exists());

        // Anonymising a person: her drafts go (addressed to her, or naming her as a trainee);
        // validated invoices are accounting records kept 10 years, never changed (spec § 4.7).
        FicheLinks::registerAnonymisation('finance.invoices', fn (array $personIds) => InvoiceAnonymisation::deleteDrafts($personIds));
        // Free invoices name their client and co-contractors directly (2026-11-20): an import never takes
        // such a fiche back; a merge repoints the drafts (validated pieces and their payouts stay frozen).
        FicheLinks::registerLinked('finance.free-invoices', fn (string $type, string $id): bool => FreeInvoices::links($type, $id));
        FicheLinks::registerMerge('finance.free-invoices', fn (string $type, string $keepId, string $dropId) => FreeInvoices::merge($type, $keepId, $dropId));
        // Her payments are kept too (10 years): their notes and reference are cleared (0.9.1).
        FicheLinks::registerAnonymisation('finance.payments', fn (array $personIds) => PaymentAnonymisation::clear($personIds));

        // Rendering a PDF (preview, archive at validation) costs a conversion.
        $by = fn (Request $request, string $name): string => $name.':'.($request->user()?->getAuthIdentifier() ?? $request->ip());
        RateLimiter::for('invoice-mail', fn (Request $request) => Limit::perMinute(20)->by($by($request, 'invoice-mail')));
        // The search of a payer (Finance › Règlements), typed letter by letter.
        RateLimiter::for('finance-lookup', fn (Request $request) => Limit::perMinute(60)->by($by($request, 'finance-lookup')));
        RateLimiter::for('finance-export', fn (Request $request) => Limit::perMinute(20)->by($by($request, 'finance-export')));
        // Recomputing the chain reads every archived PDF.
        RateLimiter::for('invoice-integrity', fn (Request $request) => Limit::perMinute(6)->by($by($request, 'invoice-integrity')));
        RateLimiter::for('invoice-pdf', fn (Request $request) => Limit::perMinute(30)->by('invoice-pdf:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    /**
     * The sections of the user guide on invoicing, payments and funders, each
     * shown to whoever holds every right it requires (see UserGuideCoverageTest).
     * The billing block lives on the page of a dossier: that right of Sessions
     * is named by its key. A free invoice and the payouts need the scope
     * « Tout » of the invoice rights.
     *
     * @return list<GuideSection>
     */
    private static function guideSections(): array
    {
        $billing = 'Facturation';
        $payments = 'Règlements et relances';
        $funders = 'Financeurs';
        $all = [AccessScope::All];

        return [
            new GuideSection('finance.to_invoice', $billing, 'Voir ce qui reste à facturer', 1, 'facturation/a-facturer.md', [Permissions::VIEW]),
            new GuideSection('finance.invoices', $billing, 'Consulter et exporter les factures', 2, 'facturation/consulter.md', [Permissions::VIEW]),
            new GuideSection('finance.plan', $billing, "Régler la facturation d'un dossier", 3, 'facturation/rythme.md', [Permissions::MANAGE, Permissions::VIEW, 'sessions.dossiers.view']),
            new GuideSection('finance.drafts', $billing, 'Préparer une facture', 4, 'facturation/preparer.md', [Permissions::MANAGE, Permissions::VIEW]),
            new GuideSection('finance.validate', $billing, "Valider une facture et vérifier l'intégrité", 5, 'facturation/valider.md', [Permissions::VALIDATE, Permissions::VIEW]),
            new GuideSection('finance.send', $billing, 'Envoyer une facture par e-mail', 6, 'facturation/envoyer.md', [Permissions::MANAGE, Permissions::VIEW]),
            new GuideSection('finance.credit_notes', $billing, 'Corriger une facture par un avoir', 7, 'facturation/avoirs.md', [Permissions::MANAGE, Permissions::VIEW]),
            new GuideSection('finance.free', $billing, 'Facture libre et co-traitance', 8, 'facturation/facture-libre.md', [Permissions::MANAGE, Permissions::VIEW], $all),
            new GuideSection('finance.settings', $billing, 'Les réglages de facturation', 9, 'facturation/reglages.md', [Permissions::SETTINGS]),
            new GuideSection('finance.payments', $payments, 'Enregistrer les règlements', 1, 'reglements-et-relances/reglements.md', [Permissions::PAYMENTS]),
            new GuideSection('finance.reminders', $payments, 'Relancer les factures impayées', 2, 'reglements-et-relances/relances.md', [Permissions::MANAGE, Permissions::VIEW]),
            new GuideSection('finance.payouts', $payments, 'Reverser leur part aux co-traitants', 3, 'reglements-et-relances/reverser.md', [Permissions::VIEW, Permissions::PAYMENTS], $all),
            new GuideSection('finance.funders.read', $funders, 'Consulter les financeurs', 1, 'financeurs/consulter.md', [Permissions::FUNDERS_VIEW]),
            new GuideSection('finance.funders.manage', $funders, 'Ajouter un financeur et régler sa facturation', 2, 'financeurs/gerer.md', [Permissions::FUNDERS_MANAGE, Permissions::FUNDERS_VIEW]),
        ];
    }
}
