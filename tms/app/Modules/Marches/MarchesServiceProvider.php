<?php

namespace App\Modules\Marches;

use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\FicheBlocks;
use App\Modules\Marches\Blocks\DossierCommitmentBlock;
use App\Modules\Marches\Blocks\FunderCommitmentsBlock;
use App\Modules\Marches\Blocks\SessionCommitmentBlock;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Todo\MarchesTodo;
use App\Modules\Sessions\Public\DossierBlocks;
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
        CorePermissions::registerModule('marches', Permissions::all(), Permissions::defaultsFor(...), Permissions::labels(), Permissions::GROUP, Permissions::scoped(), Permissions::defaultScopesFor(...));

        MorphAliases::register([
            PublicCommitment::MORPH_ALIAS => PublicCommitment::class,
            CommitmentLot::MORPH_ALIAS => CommitmentLot::class,
            CommitmentLotTraining::MORPH_ALIAS => CommitmentLotTraining::class,
            CommitmentSessionLink::MORPH_ALIAS => CommitmentSessionLink::class,
            CommitmentFundingLink::MORPH_ALIAS => CommitmentFundingLink::class,
            CommitmentOrder::MORPH_ALIAS => CommitmentOrder::class,
        ]);
    }

    public function boot(): void
    {
        self::registerReferenceUsage();
        self::registerTrainingUsage();

        SessionBlocks::register('marches.session', fn (string $sessionId, User $viewer) => SessionCommitmentBlock::for($sessionId, $viewer));
        DossierBlocks::register('marches.dossier', fn (string $dossierId, User $viewer) => DossierCommitmentBlock::for($dossierId, $viewer), 5);
        FicheBlocks::register('organisation', 'marches.funder', fn (string $id, User $viewer) => FunderCommitmentsBlock::for($id, $viewer));
        MarchesTodo::register();

        // A commitment of another organisme (RLS), in the trash or outside the scope of marches.view is a 404.
        Route::bind('commitment', function (string $value): PublicCommitment {
            $user = auth()->user();
            if (! Str::isUuid($value) || ! $user instanceof User) {
                throw (new ModelNotFoundException)->setModel(PublicCommitment::class, [$value]);
            }

            return MarchesVisibility::commitments($user, Permissions::VIEW)->whereKey($value)->firstOrFail();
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
        ];
    }
}
