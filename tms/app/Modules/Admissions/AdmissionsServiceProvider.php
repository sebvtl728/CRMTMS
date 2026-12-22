<?php

namespace App\Modules\Admissions;

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Alternance\AlternanceFacts;
use App\Modules\Admissions\ApiReceptions\CandidatureFigures;
use App\Modules\Admissions\ApiReceptions\ReceptionGdpr;
use App\Modules\Admissions\ApiReceptions\ReceptionIntake;
use App\Modules\Admissions\Booklet\BookletEvaluation;
use App\Modules\Admissions\Booklet\BookletMonth;
use App\Modules\Admissions\Booklet\BookletVisit;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureEntryFacts;
use App\Modules\Admissions\Candidatures\CandidatureFile;
use App\Modules\Admissions\Candidatures\CandidaturePrescriptions;
use App\Modules\Admissions\Candidatures\EntrySituation;
use App\Modules\Admissions\Candidatures\PositioningPieces;
use App\Modules\Admissions\Crm\CandidatureLinks;
use App\Modules\Admissions\Crm\CandidaturesBlock;
use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Admissions\Demo\AdmissionsDemo;
use App\Modules\Admissions\Gdpr\CandidatureAnonymisation;
use App\Modules\Admissions\Gdpr\PersonCandidaturesExport;
use App\Modules\Admissions\History\CandidatureHistory;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingFollowUp;
use App\Modules\Admissions\InfoMeetings\InfoMeetingInvitations;
use App\Modules\Admissions\OnlineTests\OnlineAttempt;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Admissions\Positioning\PositioningSending;
use App\Modules\Admissions\Positioning\PositioningSendings;
use App\Modules\Admissions\Todo\AdmissionsTodo;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Catalogue\Brochures;
use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\FicheBlocks;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Sessions\Public\Admission;
use App\Modules\Sessions\Public\ArchivePieces;
use App\Modules\Sessions\Public\DossierBlocks;
use App\Modules\Sessions\Public\DossierListNotices;
use App\Modules\Sessions\Public\EntryFacts;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Public\Prescriptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Module Admissions: candidatures of CRM people, their alternance contract
 * and custom fields. Reaches the other modules through their public services
 * only; nobody imports it: it declares itself in their registries.
 */
class AdmissionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // In register(): the catalogue must be complete before
        // AccessServiceProvider::boot() defines one gate per permission.
        foreach (Permissions::GROUPS as $group => $permissions) {
            CorePermissions::registerModule(
                'admissions.'.explode('.', $permissions[0])[1],
                $permissions,
                fn (Role $role): array => array_values(array_intersect(Permissions::defaultsFor($role), $permissions)),
                Permissions::labels(),
                $group,
                array_values(array_intersect(Permissions::scoped(), $permissions)),
                fn (Role $role): array => array_intersect_key(Permissions::defaultScopesFor($role), array_flip($permissions)),
                screen: ScreenModule::Formations,
                requires: Permissions::requires(),
                withoutScopes: array_intersect_key(Permissions::withoutScopes(), array_flip($permissions)),
            );
        }

        CustomFieldValues::registerEntity();

        MorphAliases::register([
            Candidature::MORPH_ALIAS => Candidature::class,
            CandidatureFile::MORPH_ALIAS => CandidatureFile::class,
            AlternanceContract::MORPH_ALIAS => AlternanceContract::class,
            PositioningSending::MORPH_ALIAS => PositioningSending::class,
            OnlineTest::MORPH_ALIAS => OnlineTest::class,
            InfoMeeting::MORPH_ALIAS => InfoMeeting::class,
            OnlineAttempt::MORPH_ALIAS => OnlineAttempt::class,
            BookletMonth::MORPH_ALIAS => BookletMonth::class,
            BookletEvaluation::MORPH_ALIAS => BookletEvaluation::class,
            BookletVisit::MORPH_ALIAS => BookletVisit::class,
        ]);

        PositioningSendings::registerTemplate();
        InfoMeetingInvitations::registerTemplate();
        InfoMeetingFollowUp::registerTemplate();
    }

    public function boot(): void
    {
        // External API: POST /api/v1/candidatures and /api/v1/listes-stagiaires.
        ApiFunctions::register('candidatures.receive', ReceptionIntake::handleCandidature(...));
        ApiFunctions::register('trainee_lists.receive', ReceptionIntake::handleTraineeList(...));
        CandidatureFigures::register();
        AdmissionsTodo::register();
        DossierListNotices::register('admissions.dossier_to_create', function (User $viewer): ?array {
            if (! $viewer->can(Permissions::CANDIDATURES_UPDATE) || Admission::dossierCreationDasIds($viewer) === []) {
                return null;
            }
            $n = AdmissionsTodo::dossiersToCreate($viewer);

            return $n === 0 ? null : [
                'text' => $n.' '.($n > 1 ? 'candidats admis' : 'candidat admis').' : dossier à créer',
                'href' => AdmissionsTodo::DOSSIER_TO_CREATE_URL,
                'rows' => AdmissionsTodo::dossierToCreateRows($viewer),
            ];
        });
        Trash\AdmissionsTrash::register();
        foreach (self::guideSections() as $section) {
            UserGuide::register($section);
        }
        DemoData::register('admissions', AdmissionsDemo::seed(...), ['core', 'catalogue', 'crm']);
        self::registerReferenceUsage();
        self::registerTrainingUsage();
        self::registerCrm();
        Quality\AdmissionsMeasures::register();
        // The documents of a dossier know its alternance contract (convention d'apprentissage / de professionnalisation).
        // Marchés M5: the prescription of a candidature, read by Marches and Documents through Sessions.
        ArchivePieces::register('admissions', fn (string $sessionId, User $viewer): array => PositioningPieces::for($sessionId, $viewer));
        Prescriptions::register(fn (array $dossierIds): array => CandidaturePrescriptions::forDossiers($dossierIds));
        // Marchés M6b: France Travail id, RQTH and NIR of a candidature, read by the Région export through Sessions.
        EntryFacts::register(fn (array $dossierIds): array => CandidatureEntryFacts::forDossiers($dossierIds));
        Paperwork::registerAlternance(fn (string $dossierId): ?array => AlternanceFacts::forDossier($dossierId));
        Paperwork::registerAlternanceMany(fn (array $dossierIds): array => AlternanceFacts::forDossiers($dossierIds));
        Paperwork::registerAlternanceApprentices(fn (array $dossierIds): array => AlternanceFacts::apprentices($dossierIds));
        FollowUpBooklets::registerDrawingsInUse(fn (array $paths): array => Booklet\BookletAnonymisation::drawingsInUse($paths));
        Paperwork::registerAlternanceDossiers(fn () => AlternanceFacts::dossierIds());
        Paperwork::registerAlternanceParcours(fn () => AlternanceFacts::parcours());
        Paperwork::registerAlternanceCovering(fn (string $from, string $to): array => AlternanceFacts::covering($from, $to));
        Paperwork::registerLegalRepresentatives(fn (array $dossierIds): array => AlternanceFacts::legalRepresentatives($dossierIds));
        // The apprenticeship booklet PDF (Sessions) takes its cover, partners, contract, modules and annexes from the candidature.
        FollowUpBooklets::registerCompanyPdfHeader(fn (string $dossierId, string $personId): ?array => app(Booklet\ApprenticeshipHeader::class)->for($dossierId, $personId));

        // A test sent to a candidate stays downloadable from the history once trashed in the library.
        Brochures::registerSentCheck('admissions.positioning', fn (string $versionId): bool => DB::table('positioning_sending_versions')->where('brochure_version_id', $versionId)->exists());

        // The dossier of an apprenant shows its candidature.
        DossierBlocks::register('admissions.candidature', function (string $dossierId, User $viewer): ?array {
            if (! $viewer->can(Permissions::CANDIDATURES_VIEW)) {
                return null;
            }
            $rows = Candidature::query()->where('dossier_id', $dossierId)->get()
                ->filter(fn (Candidature $c) => AdmissionsVisibility::allows($viewer, Permissions::CANDIDATURES_VIEW, $c))
                ->map(function (Candidature $c): array {
                    // Marchés M5: who oriented the candidate, read on the dossier.
                    $p = CandidaturePrescriptions::forDossiers([(string) $c->dossier_id])[(string) $c->dossier_id] ?? null;
                    $prescription = $p === null ? null : 'orienté(e) par '.$p['prescriber_label']
                        .($p['number'] !== null ? ', prescription n° '.$p['number'] : '')
                        .($p['prescribed_on'] !== null ? ' du '.CarbonImmutable::parse($p['prescribed_on'])->format('d/m/Y') : '');

                    return ['id' => $c->id, 'title' => $c->number, 'subtitle' => implode(' · ', array_filter([$c->status->label(), $prescription])), 'href' => "/admissions/candidatures/{$c->id}"];
                })
                ->values()->all();

            return $rows === [] ? null : ['title' => 'Candidature', 'empty' => 'Aucune candidature.', 'rows' => $rows];
        }, 10);

        // 404 outside the view scope; the trash too for who may restore.
        Route::bind('candidature', function (string $value): Candidature {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Candidature::class, [$value]);
            }
            $user = request()->user();
            $query = Candidature::query();
            if (! $user instanceof User) {
                return $query->findOrFail($value);
            }
            if (Scopes::of($user, Permissions::CANDIDATURES_DELETE) !== null) {
                $query->withTrashed();
            }

            return AdmissionsVisibility::candidatures($query, $user)->findOrFail($value);
        });

        // 404 outside the view scope; the trash too for who may delete.
        Route::bind('infoMeeting', function (string $value): InfoMeeting {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(InfoMeeting::class, [$value]);
            }
            $user = request()->user();
            $query = InfoMeeting::query();
            if (! $user instanceof User) {
                return $query->findOrFail($value);
            }
            if (Scopes::of($user, Permissions::CANDIDATURES_DELETE) !== null) {
                $query->withTrashed();
            }

            return AdmissionsVisibility::infoMeetings($query, $user)->findOrFail($value);
        });

        // The former addresses of the apprenticeship booklet (redirected): 404 out of the scope of
        // sessions.booklets.manage on the dossier's booklet; without dossier, out of the candidature's view scope.
        Route::bind('bookletCandidature', function (string $value): Candidature {
            $user = request()->user();
            if (! Str::isUuid($value) || ! $user instanceof User) {
                throw (new ModelNotFoundException)->setModel(Candidature::class, [$value]);
            }
            $candidature = Candidature::query()->whereNull('anonymised_at')->whereIn('id', AlternanceContract::query()->select('candidature_id'))->find($value);
            $reachable = $candidature !== null && ($candidature->dossier_id !== null
                ? FollowUpBooklets::url($user, $candidature->dossier_id, $candidature->person_id) !== null
                : AdmissionsVisibility::candidatures(Candidature::query()->whereKey($candidature->id), $user)->exists());
            if (! $reachable) {
                throw (new ModelNotFoundException)->setModel(Candidature::class, [$value]);
            }

            return $candidature;
        });
    }

    /**
     * What the module adds to the CRM fiches: the block « Candidatures » of a
     * person (with « Ouvrir une candidature »), her history, and what the
     * fiches keep (import undo, merge, anonymisation, RGPD export and
     * retention).
     */
    public static function registerCrm(): void
    {
        FicheBlocks::register('person', 'admissions.candidatures', fn (string $id, User $viewer) => CandidaturesBlock::for($id, $viewer));
        CandidatureHistory::registerOnFiches();
        FicheLinks::registerLinked('admissions.candidatures', fn (string $type, string $id): bool => CandidatureLinks::linked($type, $id));
        FicheLinks::registerMerge('admissions.candidatures', fn (string $type, string $keepId, string $dropId) => CandidatureLinks::merge($type, $keepId, $dropId));
        FicheLinks::registerAnonymisation('admissions.candidatures', fn (array $personIds) => app(CandidatureAnonymisation::class)->forPeople($personIds));
        FicheLinks::registerTrash('admissions.candidatures', fn (string $personId, CarbonImmutable $at, bool $trashed) => CandidatureLinks::followPersonTrash($personId, $at, $trashed));
        FicheLinks::registerRetentionHold('admissions.candidatures', fn (CarbonImmutable $threshold) => CandidatureLinks::retentionHold($threshold));
        FicheLinks::registerMerge('admissions.api_receptions', fn (string $type, string $keepId, string $dropId) => ReceptionGdpr::merge($type, $keepId, $dropId));
        FicheLinks::registerAnonymisation('admissions.api_receptions', fn (array $personIds) => ReceptionGdpr::anonymise($personIds));
        FicheLinks::registerExport('admissions.api_receptions', fn (string $personId): array => ReceptionGdpr::export($personId), [Permissions::CANDIDATURES_VIEW]);
        FicheLinks::registerExport('admissions', fn (string $personId): array => PersonCandidaturesExport::for($personId), [Permissions::CANDIDATURES_VIEW, Permissions::SENSITIVE_VIEW, Permissions::RQTH_VIEW, Permissions::ADAPTATION_VIEW, Permissions::INTERVIEW_REPORT_VIEW]);
    }

    /**
     * The « Candidats » chapter of the user guide, each section shown to
     * whoever holds every right it requires (see UserGuideCoverageTest). The
     * rights of other modules are named by their key: Admissions reaches
     * neither the Catalogue nor Sessions permissions classes.
     *
     * @return list<GuideSection>
     */
    private static function guideSections(): array
    {
        $chapter = 'Candidats et admissions';
        $view = Permissions::CANDIDATURES_VIEW;
        $update = Permissions::CANDIDATURES_UPDATE;

        return [
            new GuideSection('admissions.read', $chapter, 'Consulter les candidats', 1, 'candidats/consulter.md', [$view]),
            new GuideSection('admissions.write', $chapter, 'Ouvrir une candidature et la faire avancer', 2, 'candidats/ouvrir-et-faire-avancer.md', [$update, $view]),
            new GuideSection('admissions.positioning', $chapter, 'Faire passer le test de positionnement', 3, 'candidats/test-de-positionnement.md', [Permissions::POSITIONING_MANAGE, $view]),
            new GuideSection('admissions.positioning.tests', $chapter, 'Préparer les tests de positionnement', 4, 'candidats/preparer-les-tests.md', ['catalogue.manage', 'catalogue.view']),
            new GuideSection('admissions.alternance', $chapter, "Saisir le contrat d'alternance", 5, 'candidats/contrat-d-alternance.md', [$update, $view]),
            new GuideSection('admissions.alternance.documents', $chapter, "Les documents d'un alternant", 6, 'candidats/documents-de-l-alternant.md', [$view]),
            new GuideSection('admissions.dossier', $chapter, 'Créer le dossier de formation', 7, 'candidats/creer-le-dossier.md', [$update, $view, 'sessions.dossiers.update']),
            new GuideSection('admissions.sensitive', $chapter, 'Le numéro de sécurité sociale (NIR)', 8, 'candidats/donnees-sensibles.md', [Permissions::SENSITIVE_VIEW, $view]),
            new GuideSection('admissions.rqth', $chapter, 'La RQTH', 8, 'candidats/rqth.md', [Permissions::RQTH_VIEW, $view]),
            new GuideSection('admissions.adaptation', $chapter, "Les besoins d'adaptation", 8, 'candidats/besoins-d-adaptation.md', [Permissions::ADAPTATION_VIEW, $view]),
            new GuideSection('admissions.interview_report', $chapter, "Le compte rendu d'entretien", 8, 'candidats/compte-rendu-d-entretien.md', [Permissions::INTERVIEW_REPORT_VIEW, $view]),
            new GuideSection('admissions.info_meetings', $chapter, 'Animer une info collective', 2, 'candidats/infos-collectives.md', [Permissions::INFO_MEETINGS_MANAGE, Permissions::INFO_MEETINGS_VIEW]),
            new GuideSection('admissions.info_meetings.activate', $chapter, "Activer les infos collectives d'un DAS", 2, 'candidats/activer-les-infos-collectives.md', [Permissions::INFO_MEETINGS_ACTIVATE, Permissions::INFO_MEETINGS_VIEW]),
            new GuideSection('admissions.info_meetings.read', $chapter, 'Consulter les infos collectives', 2, 'candidats/consulter-les-infos-collectives.md', [Permissions::INFO_MEETINGS_VIEW]),
            new GuideSection('admissions.info_meetings.entries', $chapter, 'Valider les fiches reçues', 2, 'candidats/fiches-recues.md', [Permissions::INFO_MEETINGS_VALIDATE, Permissions::INFO_MEETINGS_VIEW]),
            new GuideSection('admissions.id_scan', $chapter, "Scanner une pièce d'identité", 2, 'candidats/scanner-une-piece-d-identite.md', [Permissions::ID_SCAN, Permissions::INFO_MEETINGS_VIEW]),
            new GuideSection('admissions.api_receptions', $chapter, "Valider les candidatures reçues par l'API", 2, 'candidats/recues-par-l-api.md', [Permissions::API_RECEPTIONS_REVIEW, $update, $view]),
            new GuideSection('admissions.trash', $chapter, 'Mettre une candidature à la corbeille et la restaurer', 9, 'candidats/corbeille.md', [Permissions::CANDIDATURES_DELETE, $view]),
            new GuideSection('admissions.settings', $chapter, 'Réglages : modèles de livret', 10, 'candidats/reglages.md', [Permissions::SETTINGS]),
        ];
    }

    public static function registerReferenceUsage(): void
    {
        ReferenceUsage::register(ReferenceList::Das, 'candidatures', 'das_id');
        ReferenceUsage::register(ReferenceList::ContactOrigin, 'candidatures', 'origin_id');
        ReferenceUsage::register(ReferenceList::CandidatureRefusalReason, 'candidatures', 'decision_reason_id');
        foreach (EntrySituation::LISTS as $column => $list) {
            ReferenceUsage::register($list, 'candidatures', $column);
        }
        ReferenceUsage::register(ReferenceList::Das, 'online_test_das', 'das_id');
        ReferenceUsage::register(ReferenceList::Das, 'info_meetings', 'das_id');
        ReferenceUsage::register(ReferenceList::ContactOrigin, 'info_meetings', 'origin_id');
        ReferenceUsage::register(ReferenceList::Das, 'api_receptions', 'das_id');
    }

    public static function registerTrainingUsage(): void
    {
        TrainingUsage::register('candidatures', fn (string $trainingId): bool => Candidature::withTrashed()->where('training_id', $trainingId)->exists());
        TrainingUsage::register('info_meetings', fn (string $trainingId): bool => DB::table(InfoMeeting::TRAININGS_TABLE)->where('training_id', $trainingId)->exists());
    }
}
