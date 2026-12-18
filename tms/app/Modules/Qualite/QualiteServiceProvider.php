<?php

namespace App\Modules\Qualite;

use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Qualite\Demo\QualiteDemo;
use App\Modules\Qualite\Qualiopi\QualityIndicator;
use App\Modules\Qualite\Qualiopi\QualityProof;
use App\Modules\Qualite\Registers\Complaint;
use App\Modules\Qualite\Registers\ImprovementAction;
use App\Modules\Qualite\Registers\RegisterMeasures;
use Illuminate\Support\ServiceProvider;

/**
 * Module Qualité: the Qualiopi file (referential 2026, the organisme's work
 * on each indicator, proofs, automatic measures declared by the other
 * modules through Qualite\Public\Measures, audit export).
 */
class QualiteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        CorePermissions::registerModule('qualite', Permissions::all(), Permissions::defaultsFor(...), Permissions::labels(), Permissions::GROUP, screen: ScreenModule::Qualite, requires: Permissions::requires());

        MorphAliases::register([
            QualityIndicator::MORPH_ALIAS => QualityIndicator::class,
            QualityProof::MORPH_ALIAS => QualityProof::class,
            Complaint::MORPH_ALIAS => Complaint::class,
            ImprovementAction::MORPH_ALIAS => ImprovementAction::class,
        ]);
    }

    public function boot(): void
    {
        DemoData::register('qualite', QualiteDemo::seed(...), ['core']);
        foreach (self::guideSections() as $section) {
            UserGuide::register($section);
        }
        ReferenceUsage::register(ReferenceList::ComplaintChannel, 'quality_complaints', 'channel_id');
        ReferenceUsage::register(ReferenceList::ImprovementSource, 'quality_actions', 'source_id');
        RegisterMeasures::register();
    }

    /**
     * The sections of the user guide on the Qualiopi file and its registers.
     *
     * @return list<GuideSection>
     */
    private static function guideSections(): array
    {
        $chapter = 'Qualité et Qualiopi';

        return [
            new GuideSection('qualite.read', $chapter, 'Consulter le dossier Qualiopi', 1, 'qualite/consulter.md', [Permissions::VIEW]),
            new GuideSection('qualite.manage', $chapter, 'Tenir le dossier Qualiopi', 2, 'qualite/tenir.md', [Permissions::MANAGE, Permissions::VIEW]),
            new GuideSection('qualite.registers', $chapter, "Les réclamations et les actions d'amélioration", 3, 'qualite/registres.md', [Permissions::MANAGE, Permissions::VIEW]),
        ];
    }
}
