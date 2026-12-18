<?php

namespace App\Modules\Marches;

use App\Modules\Catalogue\RegionDataTrainings;
use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\FicheBlocks;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Crm\Public\OpportunityBlocks;
use App\Modules\Crm\Public\OpportunityKinds;
use App\Modules\Finance\Public\CommitmentDueCheck;
use App\Modules\Finance\Public\CommitmentReferences;
use App\Modules\Finance\Public\InvoiceAnnexes;
use App\Modules\Finance\Public\InvoicedElsewhere;
use App\Modules\Marches\Billing\Installment;
use App\Modules\Marches\Billing\MarchesDueCheck;
use App\Modules\Marches\Billing\MarketFundings;
use App\Modules\Marches\Billing\MarketSessions;
use App\Modules\Marches\Billing\TraineeAnnex;
use App\Modules\Marches\Blocks\DossierCommitmentBlock;
use App\Modules\Marches\Blocks\FunderCommitmentsBlock;
use App\Modules\Marches\Blocks\PrescriberCodeBlock;
use App\Modules\Marches\Blocks\RegionDossierBlock;
use App\Modules\Marches\Blocks\SessionCommitmentBlock;
use App\Modules\Marches\Blocks\TenderBlock;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\Commitments\CommitmentMember;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\LotFundingProposal;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Orders\CommitmentOrderSession;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Marches\Region\RegionPersonData;
use App\Modules\Marches\Region\RegionPrescriberCode;
use App\Modules\Marches\Region\RegionTrainings;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderDocument;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Marches\Tenders\TenderMember;
use App\Modules\Marches\Tenders\TenderStageSync;
use App\Modules\Marches\Tenders\TenderWriter;
use App\Modules\Marches\Todo\MarchesTodo;
use App\Modules\Marches\Todo\TendersTodo;
use App\Modules\Sessions\Public\DossierBlocks;
use App\Modules\Sessions\Public\FundingProposals;
use App\Modules\Sessions\Public\SessionBlocks;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Module Marchés publics: public commitments (markets, framework agreements,
 * conventions, individual aids) with their lots, the sessions and fundings
 * linked to them and the places they hold. Reaches the other modules through
 * their public services only; no other module imports it.
 */
class MarchesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (Permissions::GROUPS as $group => $permissions) {
            CorePermissions::registerModule(
                $group === Permissions::GROUP ? 'marches' : 'marches.settings',
                $permissions,
                fn (Role $role): array => array_values(array_intersect(Permissions::defaultsFor($role), $permissions)),
                Permissions::labels(),
                $group,
                array_values(array_intersect(Permissions::scoped(), $permissions)),
                fn (Role $role): array => array_intersect_key(Permissions::defaultScopesFor($role), array_flip($permissions)),
                screen: ScreenModule::Finances,
                requires: Permissions::requires(),
            );
        }

        MorphAliases::register([
            PublicCommitment::MORPH_ALIAS => PublicCommitment::class,
            RegionPrescriberCode::MORPH_ALIAS => RegionPrescriberCode::class,
            RegionEntryForm::MORPH_ALIAS => RegionEntryForm::class,
            CommitmentLot::MORPH_ALIAS => CommitmentLot::class,
            CommitmentLotTraining::MORPH_ALIAS => CommitmentLotTraining::class,
            CommitmentSessionLink::MORPH_ALIAS => CommitmentSessionLink::class,
            CommitmentFundingLink::MORPH_ALIAS => CommitmentFundingLink::class,
            CommitmentOrder::MORPH_ALIAS => CommitmentOrder::class,
            CommitmentOrderSession::MORPH_ALIAS => CommitmentOrderSession::class,
            CommitmentMember::MORPH_ALIAS => CommitmentMember::class,
            Installment::MORPH_ALIAS => Installment::class,
            Tender::MORPH_ALIAS => Tender::class,
            TenderLot::MORPH_ALIAS => TenderLot::class,
            TenderMember::MORPH_ALIAS => TenderMember::class,
            TenderDocument::MORPH_ALIAS => TenderDocument::class,
        ]);
    }

    public function boot(): void
    {
        self::registerReferenceUsage();
        self::registerTrainingUsage();

        SessionBlocks::register('marches.session', fn (string $sessionId, User $viewer) => SessionCommitmentBlock::for($sessionId, $viewer));
        // « Inscrire des particuliers » on a session filed under a lot: funded by the market at the price of the lot.
        FundingProposals::register(LotFundingProposal::NAME, LotFundingProposal::propose(...), LotFundingProposal::attach(...));
        DossierBlocks::register('marches.dossier', fn (string $dossierId, User $viewer) => DossierCommitmentBlock::for($dossierId, $viewer), 5);
        DossierBlocks::register('marches.region', fn (string $dossierId, User $viewer) => RegionDossierBlock::for($dossierId, $viewer), 6);
        FicheBlocks::register('organisation', 'marches.funder', fn (string $id, User $viewer) => FunderCommitmentsBlock::for($id, $viewer));
        // Marchés M6b: the Région forms of a person follow her anonymisation, merge and GDPR export.
        FicheLinks::registerAnonymisation('marches.region_forms', fn (array $personIds) => RegionPersonData::anonymise($personIds));
        FicheLinks::registerMerge('marches.region_forms', fn (string $type, string $keepId, string $dropId) => RegionPersonData::merge($type, $keepId, $dropId));
        FicheLinks::registerExport('marches.region_forms', fn (string $personId): array => RegionPersonData::export($personId), [Permissions::VIEW]);
        // The information meetings of a training under a live Région lot ask the Région data of the candidates.
        RegionDataTrainings::register('marches.region', fn () => RegionTrainings::declared());
        FicheBlocks::register('organisation', 'marches.region-prescriber', fn (string $id, User $viewer) => PrescriberCodeBlock::for($id, $viewer));
        MarchesTodo::register();
        // Billing (M4): Finance keeps the pieces, Marches tells it what the commitments invoice.
        InvoicedElsewhere::register('marches', fn (array $fundingIds) => MarketFundings::invoicedElsewhere($fundingIds));
        InvoicedElsewhere::registerSessions('marches', fn (array $sessionIds) => MarketSessions::invoicedElsewhere($sessionIds));
        CommitmentReferences::register('marches', fn (string $fundingId) => MarketFundings::reference($fundingId));
        CommitmentDueCheck::register('marches', fn (array $draft) => MarchesDueCheck::check($draft));
        InvoiceAnnexes::register('marches', fn (array $piece) => TraineeAnnex::of($piece));
        TendersTodo::register();
        // An appel d'offres is an opportunity of its own kind (stages of tender_stage), created from Marchés.
        // The rights of an appel d'offres are those of the opportunities; « Gagné » needs a won lot.
        OpportunityKinds::register(TenderWriter::KIND, 'Appel d\'offres', ReferenceList::TenderStage,
            fn (User $user): bool => $user->can('crm.opportunities.update'), '/marches/tenders/create', TenderStageSync::checkMove(...));
        OpportunityBlocks::register('marches.tender', TenderBlock::for(...));

        // A commitment of another organisme (RLS), in the trash or outside the scope of marches.view is a 404.
        Route::bind('commitment', function (string $value): PublicCommitment {
            $user = auth()->user();
            if (! Str::isUuid($value) || ! $user instanceof User) {
                throw (new ModelNotFoundException)->setModel(PublicCommitment::class, [$value]);
            }

            return MarchesVisibility::commitments($user, Permissions::VIEW)->whereKey($value)->firstOrFail();
        });
        // An appel d'offres of another organisme (RLS) or whose opportunity is out of reading reach is a 404.
        Route::bind('tender', function (string $value): Tender {
            $user = auth()->user();
            $tender = $user instanceof User && Str::isUuid($value) ? Tender::query()->find($value) : null;
            if ($tender === null || app(Opportunities::class)->find($tender->opportunity_id, $user) === null) {
                throw (new ModelNotFoundException)->setModel(Tender::class, [$value]);
            }

            return $tender;
        });
        foreach (self::guideSections() as $section) {
            UserGuide::register($section);
        }
    }

    /**
     * Reference columns of the module (an item in use cannot be deleted).
     * Public so tests can re-register after ReferenceUsage::flush().
     */
    public static function registerReferenceUsage(): void
    {
        ReferenceUsage::register(ReferenceList::CommitmentType, 'public_commitments', 'type_id');
        ReferenceUsage::register(ReferenceList::Das, 'public_commitments', 'das_id');
        ReferenceUsage::register(ReferenceList::CommitmentBillingMode, 'public_commitments', 'billing_mode_id');
        ReferenceUsage::register(ReferenceList::PricingUnit, 'commitment_lots', 'pricing_unit_id');
        ReferenceUsage::register(ReferenceList::RegionGeneralObjective, 'commitment_lots', 'region_general_objective_id');
        ReferenceUsage::register(ReferenceList::RegionPrescriberType, 'region_prescriber_codes', 'prescriber_type_id');
        foreach (RegionEntryForm::LISTS as $column => $list) {
            ReferenceUsage::register(ReferenceList::from($list), 'region_entry_forms', $column);
        }
        ReferenceUsage::register(ReferenceList::TenderRole, 'tenders', 'own_role_id');
        ReferenceUsage::register(ReferenceList::TenderRole, 'tender_members', 'role_id');
        ReferenceUsage::register(ReferenceList::TenderRole, 'public_commitments', 'own_role_id');
        ReferenceUsage::register(ReferenceList::TenderRole, 'commitment_members', 'role_id');
        ReferenceUsage::register(ReferenceList::TenderLotResult, 'tender_lots', 'result_id');
        ReferenceUsage::register(ReferenceList::TenderDocumentType, 'tender_documents', 'type_id');
    }

    /** A training covered by a lot (deleted lots aside) is never deleted from the catalogue. */
    public static function registerTrainingUsage(): void
    {
        TrainingUsage::register('marches.lots', fn (string $trainingId): bool => CommitmentLotTraining::query()->where('training_id', $trainingId)
            ->whereIn('lot_id', CommitmentLot::query()->select('id'))->exists());
    }

    /** @return list<GuideSection> */
    private static function guideSections(): array
    {
        $chapter = 'Marchés publics';

        return [
            new GuideSection('marches.read', $chapter, 'Consulter les marchés publics', 1, 'marches/consulter.md', [Permissions::VIEW]),
            new GuideSection('marches.manage', $chapter, 'Gérer les marchés publics', 2, 'marches/gerer.md', [Permissions::MANAGE, Permissions::VIEW]),
            new GuideSection('marches.settings', $chapter, 'Les réglages des marchés publics', 3, 'marches/reglages.md', [Permissions::SETTINGS]),
        ];
    }
}
