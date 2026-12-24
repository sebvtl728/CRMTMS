<?php

namespace App\Modules\Crm;

use App\Modules\Catalogue\Brochures;
use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\PrimaryRoleChanged;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleScopesChanged;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Access\ScreenModule;
use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Signatures\Events\SignatureCompleted;
use App\Modules\Core\Signatures\Signatures;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Activities\ActivitiesProvider;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Activities\ActivityAssigned;
use App\Modules\Crm\Activities\ActivityAssignmentsProvider;
use App\Modules\Crm\Activities\ActivityPolicy;
use App\Modules\Crm\Activities\SendActivityAssigned;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Brochures\BrochureSending;
use App\Modules\Crm\Brochures\BrochureSendingsProvider;
use App\Modules\Crm\Dashboard\Indicators;
use App\Modules\Crm\Dashboard\Indicators\ActivityIndicators;
use App\Modules\Crm\Dashboard\Indicators\MonthIndicators;
use App\Modules\Crm\Dashboard\Indicators\PipelineIndicators;
use App\Modules\Crm\Dashboard\Indicators\QuoteIndicators;
use App\Modules\Crm\Demo\CrmDemo;
use App\Modules\Crm\Gdpr\Consent;
use App\Modules\Crm\Import\HeaderChoice;
use App\Modules\Crm\Import\ImportBatch;
use App\Modules\Crm\Import\ImportProfile;
use App\Modules\Crm\Import\ImportRow;
use App\Modules\Crm\Import\ImportStamp;
use App\Modules\Crm\Interests\FicheTraining;
use App\Modules\Crm\Interests\FicheTrainings;
use App\Modules\Crm\Opportunities\OpportunitiesProvider;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityPolicy;
use App\Modules\Crm\Opportunities\OpportunityTraining;
use App\Modules\Crm\Opportunities\StageChange;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Organisations\OrganisationPolicy;
use App\Modules\Crm\Partners\PartnerFicheBlock;
use App\Modules\Crm\Partners\PartnerFicheData;
use App\Modules\Crm\Partners\PartnerIndicator;
use App\Modules\Crm\Partners\PartnerOffer;
use App\Modules\Crm\Partners\PartnerSale;
use App\Modules\Crm\Partners\PartnerVisibility;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\People\PersonPolicy;
use App\Modules\Crm\Public\FicheBlocks;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteBrochure;
use App\Modules\Crm\Quotes\QuoteLine;
use App\Modules\Crm\Quotes\QuotePolicy;
use App\Modules\Crm\Quotes\QuoteSignatures;
use App\Modules\Crm\Quotes\QuoteSignedCopy;
use App\Modules\Crm\Quotes\QuotesProvider;
use App\Modules\Crm\Quotes\QuoteTransitions;
use App\Modules\Crm\Quotes\QuoteWin;
use App\Modules\Crm\Revenue\RevenueTarget;
use App\Modules\Crm\Search\SavedFilter;
use App\Modules\Crm\Support\CrmMailTemplates;
use App\Modules\Crm\Support\LinkedData;
use App\Modules\Crm\Timeline\Attachment;
use App\Modules\Crm\Timeline\AttachmentsProvider;
use App\Modules\Crm\Timeline\AuditProvider;
use App\Modules\Crm\Timeline\LastContact;
use App\Modules\Crm\Timeline\ModuleHistoryProvider;
use App\Modules\Crm\Timeline\Note;
use App\Modules\Crm\Timeline\NotesProvider;
use App\Modules\Crm\Timeline\Timeline;
use App\Modules\Crm\Todo\CrmTodo;
use App\Modules\Crm\Trash\CrmTrash;
use App\Modules\Crm\Visibility\CrmVisibility;
use App\Modules\Crm\Visibility\FollowedDas;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class CrmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // In register(): the catalogue must be complete before
        // AccessServiceProvider::boot() defines one gate per permission.
        CrmMailTemplates::register();
        // One theme of the « Rôles et droits » screen per domain. « Imports,
        // exports » and « RGPD » come after the Catalogue (registered by its own
        // provider): added while the application boots, still before
        // AccessServiceProvider::boot(). « RGPD » belongs to the Qualité module.
        $index = 0;
        foreach (Permissions::GROUPS as $group => $permissions) {
            $register = fn () => CorePermissions::registerModule(
                'crm.'.$index,
                $permissions,
                fn (Role $role): array => array_values(array_intersect(Permissions::defaultsFor($role), $permissions)),
                Permissions::labels(),
                $group,
                array_values(array_intersect(Permissions::scoped(), $permissions)),
                fn (Role $role): array => array_intersect_key(Permissions::defaultScopesFor($role), array_flip($permissions)),
                screen: $group === Permissions::GDPR_GROUP ? ScreenModule::Qualite : ScreenModule::Crm,
                requires: Permissions::requires(),
            );
            $index++;
            in_array($group, [Permissions::DATA_GROUP, Permissions::GDPR_GROUP], true) ? $this->app->booting($register) : $register();
        }

        MorphAliases::register([
            'organisation' => Organisation::class,
            'person' => Person::class,
            'affiliation' => Affiliation::class,
            'partner_offer' => PartnerOffer::class,
            'partner_sale' => PartnerSale::class,
            'note' => Note::class,
            'attachment' => Attachment::class,
            'saved_filter' => SavedFilter::class,
            'import_profile' => ImportProfile::class,
            'import_batch' => ImportBatch::class,
            'import_row' => ImportRow::class,
            'import_stamp' => ImportStamp::class,
            'import_header_choice' => HeaderChoice::class,
            'consent' => Consent::class,
            'opportunity' => Opportunity::class,
            'opportunity_stage_change' => StageChange::class,
            'opportunity_training' => OpportunityTraining::class,
            'fiche_training' => FicheTraining::class,
            'activity' => Activity::class,
            'quote' => Quote::class,
            'quote_line' => QuoteLine::class,
            'quote_brochure' => QuoteBrochure::class,
            'brochure_sending' => BrochureSending::class,
            'revenue_target' => RevenueTarget::class,
        ]);

        // Sources of the « Historique »; later increments tag their own.
        $this->app->tag([NotesProvider::class, AttachmentsProvider::class, AuditProvider::class, OpportunitiesProvider::class, ActivitiesProvider::class, ActivityAssignmentsProvider::class, QuotesProvider::class, BrochureSendingsProvider::class, ModuleHistoryProvider::class], Timeline::TAG);
    }

    public function boot(): void
    {
        CrmTodo::register();
        CrmTrash::register();
        foreach (self::guideSections() as $section) {
            UserGuide::register($section);
        }
        // Demo data of the sandbox (tms:demo:seed): its quotes use the catalogue's trainings.
        DemoData::register('crm', CrmDemo::seed(...), ['core', 'catalogue']);
        // Lot 1e: the dashboard cards of the CRM.
        foreach ([...ActivityIndicators::all(), ...PipelineIndicators::all(), ...QuoteIndicators::all(), ...MonthIndicators::all(), PartnerIndicator::make()] as $indicator) {
            Indicators::register($indicator);
        }
        self::registerReferenceUsage();
        FicheLinks::registerMerge('crm.partners', PartnerFicheData::merge(...));
        FicheLinks::registerAnonymisation('crm.partners', PartnerFicheData::anonymise(...));
        FicheBlocks::register('organisation', 'crm.partner', fn (string $id, User $viewer) => PartnerFicheBlock::for($id, $viewer));
        self::registerLinkedData();
        self::registerTrainingUsage();
        self::registerContactSources();
        FollowedDas::registerOnUsersPage();
        Event::listen(PrimaryRoleChanged::class, FollowedDas::onRoleChanged(...));
        // « Bon pour accord » signed online: the quote is accepted (Core\Signatures).
        Event::listen(SignatureCompleted::class, fn (SignatureCompleted $e) => QuoteSignatures::completed($e, app(QuoteTransitions::class), app(QuoteSignedCopy::class), app(QuoteWin::class)));
        Signatures::registerGuard(QuoteSignatures::SUBJECT, fn (string $quoteId): ?string => QuoteSignatures::refusal($quoteId));
        Event::listen(RoleScopesChanged::class, FollowedDas::onRoleScopesChanged(...));
        // « Confier à… »: the new responsible is told by e-mail (queued, after commit).
        Event::listen(ActivityAssigned::class, fn (ActivityAssigned $e) => SendActivityAssigned::dispatch($e->activityId, $e->byUserId, $e->message));

        // Check + download count together: 10 exports a minute per user.
        RateLimiter::for('crm-export', fn (Request $request) => Limit::perMinute(20)->by('crm-export:'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => 'Trop d\'exports en peu de temps. Réessayez dans une minute.'], 429, $headers)));

        // Revenue targets (one request per changed DAS line): 60 a minute per user.
        RateLimiter::for('revenue-targets', fn (Request $request) => Limit::perMinute(60)->by('revenue-targets:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Quote e-mails (send, reminder, « Renvoyer »): 20 a minute per user.
        RateLimiter::for('quote-mail', fn (Request $request) => Limit::perMinute(20)->by('quote-mail:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // « Envoyer une plaquette » from a fiche: 20 a minute per user.
        RateLimiter::for('brochure-mail', fn (Request $request) => Limit::perMinute(20)->by('brochure-mail:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Signed copy of a quote (upload, download): 30 a minute per user.
        RateLimiter::for('quote-signed', fn (Request $request) => Limit::perMinute(30)->by('quote-signed:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // A draft's PDF is rendered on each request (Gotenberg): 30 a minute per user.
        RateLimiter::for('quote-pdf', fn (Request $request) => Limit::perMinute(30)->by('quote-pdf:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Menu CRM, global search, saved filters: at least one « Consulter » right.
        Gate::define(Permissions::ANY_VIEW, fn (User $user): bool => Permissions::anyView($user));

        Gate::policy(Organisation::class, OrganisationPolicy::class);
        Gate::policy(Person::class, PersonPolicy::class);
        Gate::policy(Opportunity::class, OpportunityPolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Quote::class, QuotePolicy::class);

        // A fiche the user may not see is a 404, whatever the action. Trashed
        // fiches resolve too (show, restore): the controller decides.
        Route::bind('organisation', function (string $value): Organisation {
            // A malformed id is a plain 404 (PostgreSQL would raise on the uuid cast).
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Organisation::class, [$value]);
            }

            $user = request()->user();

            // A merged fiche is resolved before the visibility filter (it has
            // lost its DAS and links): only the final kept fiche must be visible.
            self::redirectIfMerged(Organisation::withTrashed()->whereKey($value)->whereNotNull('merged_into_id')->first(), $value,
                fn () => self::filters($user, Permissions::FICHES_VIEW) ? CrmVisibility::organisations(Organisation::withTrashed(), $user) : Organisation::withTrashed(), 'crm.organisations.show');

            $query = Organisation::withTrashed();
            if (self::filters($user, Permissions::FICHES_VIEW)) {
                $query = CrmVisibility::organisations($query, $user);
            }

            return self::unlessTrashedForbidden($query->findOrFail($value), $user);
        });

        Route::bind('person', function (string $value): Person {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Person::class, [$value]);
            }

            $user = request()->user();

            // A merged fiche is resolved before the visibility filter (it has
            // lost its DAS and links): only the final kept fiche must be visible.
            self::redirectIfMerged(Person::withTrashed()->whereKey($value)->whereNotNull('merged_into_id')->first(), $value,
                fn () => self::filters($user, Permissions::FICHES_VIEW) ? CrmVisibility::people(Person::withTrashed(), $user) : Person::withTrashed(), 'crm.people.show');

            $query = Person::withTrashed();
            if (self::filters($user, Permissions::FICHES_VIEW)) {
                $query = CrmVisibility::people($query, $user);
            }

            return self::unlessTrashedForbidden($query->findOrFail($value), $user);
        });

        // An affiliation is reachable through the entreprise it belongs to.
        Route::bind('affiliation', function (string $value): Affiliation {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Affiliation::class, [$value]);
            }

            $query = Affiliation::query();
            $user = request()->user();

            if ($user instanceof User) {
                // Trashed entreprises: only with crm.fiches.delete, like the fiche itself.
                $organisations = self::organisationsFor($user);
                $query->whereIn('organisation_id', (Scopes::of($user, Permissions::FICHES_VIEW) !== null ? CrmVisibility::organisations($organisations, $user) : $organisations)->select('organisations.id'));
            }

            return $query->findOrFail($value);
        });

        // A saved filter is reachable when it is the user's own or shared.
        Route::bind('savedFilter', function (string $value): SavedFilter {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(SavedFilter::class, [$value]);
            }

            $user = request()->user();
            $query = SavedFilter::query();

            return ($user instanceof User ? $query->visibleTo($user) : $query)->findOrFail($value);
        });

        // An opportunity: scope of crm.opportunities.view; on a trashed fiche only with crm.opportunities.delete.
        Route::bind('opportunity', function (string $value): Opportunity {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Opportunity::class, [$value]);
            }

            $user = request()->user();
            $query = Opportunity::query();
            if (self::filters($user, Permissions::OPPORTUNITIES_VIEW)) {
                $query = CrmVisibility::opportunities($query, $user);
            }
            $opportunity = $query->with(['organisation', 'person'])->findOrFail($value);

            $fiche = $opportunity->organisation ?? $opportunity->person;
            if ($user instanceof User && ($fiche === null || $fiche->trashed()) && ! $user->can(Permissions::OPPORTUNITIES_DELETE)) {
                throw (new ModelNotFoundException)->setModel(Opportunity::class, [$value]);
            }

            return $opportunity;
        });

        // A partner offer: any holder of crm.partners.view (the controller checks « Gérer » on « Tout »).
        Route::bind('partnerOffer', function (string $value): PartnerOffer {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(PartnerOffer::class, [$value]);
            }

            return PartnerOffer::query()->findOrFail($value);
        });

        // A partner sale: scope of crm.partners.view (404 outside it).
        Route::bind('partnerSale', function (string $value): PartnerSale {
            $user = request()->user();
            if (! Str::isUuid($value) || ! $user instanceof User) {
                throw (new ModelNotFoundException)->setModel(PartnerSale::class, [$value]);
            }

            return PartnerVisibility::sales(PartnerSale::query(), $user)->findOrFail($value);
        });

        // A quote: scope of crm.quotes.view, its opportunity must not be
        // trashed; on a trashed fiche only with crm.quotes.delete, like the opportunity.
        Route::bind('quote', function (string $value): Quote {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Quote::class, [$value]);
            }

            $user = request()->user();
            $query = Quote::query();
            if (self::filters($user, Permissions::QUOTES_VIEW)) {
                $query = CrmVisibility::quotes($query, $user);
            }
            $quote = $query->with(['company', 'opportunity.organisation', 'opportunity.person'])->findOrFail($value);

            $opportunity = $quote->opportunity;
            $fiche = $opportunity->organisation ?? $opportunity->person;
            if ($opportunity->trashed()
                || ($user instanceof User && ($fiche === null || $fiche->trashed()) && ! $user->can(Permissions::QUOTES_DELETE))) {
                throw (new ModelNotFoundException)->setModel(Quote::class, [$value]);
            }

            return $quote;
        });

        // An action: scope of crm.activities.view (its opportunity when it has
        // one, otherwise one of its fiches); on a trashed fiche only with
        // crm.fiches.delete, like the fiche (the assistant may remove actions,
        // not read the corbeille).
        Route::bind('activity', function (string $value): Activity {
            if (! Str::isUuid($value)) {
                throw (new ModelNotFoundException)->setModel(Activity::class, [$value]);
            }

            $user = request()->user();
            $query = Activity::query();
            if (self::filters($user, Permissions::ACTIVITIES_VIEW)) {
                $query = CrmVisibility::activities($query, $user);
            }
            $activity = $query->with(['organisation', 'person', 'opportunity.organisation', 'opportunity.person'])->findOrFail($value);

            if ($user instanceof User && $activity->ficheTrashed() && ! $user->can(Permissions::FICHES_DELETE)) {
                throw (new ModelNotFoundException)->setModel(Activity::class, [$value]);
            }

            return $activity;
        });

        // A note / attachment is reachable through the fiche it belongs to.
        Route::bind('note', fn (string $value): Note => self::bindOnSubject(Note::query(), $value, Note::class));
        Route::bind('attachment', fn (string $value): Attachment => self::bindOnSubject(Attachment::query(), $value, Attachment::class));
    }

    /**
     * A signed-in user holding the view right of the domain: the record must
     * be in its scope (404 otherwise). Without the right at all, nothing is
     * filtered here: the route's permission or the policy answers 403.
     *
     * @phpstan-assert-if-true User $user
     */
    private static function filters(mixed $user, string $permission): bool
    {
        return $user instanceof User && Scopes::of($user, $permission) !== null;
    }

    /**
     * @return Builder<Organisation>
     */
    private static function organisationsFor(User $user): Builder
    {
        return $user->can(Permissions::FICHES_DELETE) ? Organisation::withTrashed() : Organisation::query();
    }

    /**
     * @return Builder<Person>
     */
    private static function peopleFor(User $user): Builder
    {
        return $user->can(Permissions::FICHES_DELETE) ? Person::withTrashed() : Person::query();
    }

    /**
     * A trashed fiche is readable by URL only with crm.fiches.delete, like the
     * « corbeille » filter of the lists: anybody else gets a 404.
     *
     * @template TModel of Organisation|Person
     *
     * @param  TModel  $fiche
     * @return TModel
     */
    private static function unlessTrashedForbidden(Organisation|Person $fiche, mixed $user): Organisation|Person
    {
        if ($fiche->trashed() && $user instanceof User && ! $user->can(Permissions::FICHES_DELETE)) {
            throw (new ModelNotFoundException)->setModel($fiche::class, [$fiche->getKey()]);
        }

        return $fiche;
    }

    /**
     * A merged fiche is never acted upon: every visit goes to the fiche that
     * absorbed it, following successive merges without the visibility filter
     * (the absorbed fiches lost their DAS and links), the final kept fiche
     * must be visible (404 otherwise). A GET keeps its path (fiche, edit
     * form, timeline…); any other method gets a 303 to the kept fiche (seen
     * as a GET: a DELETE is never replayed on it).
     *
     * @template TModel of Organisation|Person
     *
     * @param  TModel|null  $merged
     * @param  callable(): Builder<TModel>  $visible
     */
    private static function redirectIfMerged(Organisation|Person|null $merged, string $value, callable $visible, string $showRoute): void
    {
        if ($merged === null || $merged->merged_into_id === null) {
            return;
        }

        $target = $merged;
        for ($hops = 0; $hops < 20 && $target !== null && $target->merged_into_id !== null; $hops++) {
            $target = $target::withTrashed()->find($target->merged_into_id);
        }

        if ($target === null || $target->merged_into_id !== null || ! $visible()->whereKey($target->getKey())->exists()) {
            throw (new ModelNotFoundException)->setModel($merged::class, [$value]);
        }

        $request = request();
        $response = $request->isMethod('GET') || $request->isMethod('HEAD')
            ? redirect()->to(str_replace($value, (string) $target->getKey(), $request->getRequestUri()))
            : redirect()->route($showRoute, $target->getKey(), 303);

        throw new HttpResponseException($response);
    }

    /**
     * @template TModel of Note|Attachment
     *
     * @param  Builder<TModel>  $query
     * @param  class-string<TModel>  $model
     * @return TModel
     */
    private static function bindOnSubject(Builder $query, string $value, string $model): Note|Attachment
    {
        if (! Str::isUuid($value)) {
            throw (new ModelNotFoundException)->setModel($model, [$value]);
        }

        $user = request()->user();

        // Subjects: the fiches the user sees, trashed ones only with crm.fiches.delete.
        // Without crm.fiches.view at all: only the trash rule (the policy answers 403).
        if ($user instanceof User) {
            $scope = Scopes::of($user, Permissions::FICHES_VIEW);
            $scoped = $scope !== null && $scope !== AccessScope::All;
            if ($scoped || ! $user->can(Permissions::FICHES_DELETE)) {
                $organisations = $scoped ? CrmVisibility::organisations(self::organisationsFor($user), $user) : self::organisationsFor($user);
                $people = $scoped ? CrmVisibility::people(self::peopleFor($user), $user) : self::peopleFor($user);
                $query->where(fn (Builder $q) => $q
                    ->where(fn (Builder $o) => $o->where('notable_type', (new Organisation)->getMorphClass())
                        ->whereIn('notable_id', $organisations->select('organisations.id')))
                    ->orWhere(fn (Builder $p) => $p->where('notable_type', (new Person)->getMorphClass())
                        ->whereIn('notable_id', $people->select('people.id'))));
            }
        }

        return $query->findOrFail($value);
    }

    /**
     * Data hanging on a fiche (LinkedData): an import undo keeps the fiche.
     * Consents are never created by an import: any consent of the person was
     * recorded since, and must stay with her fiche (proof, RGPD).
     */
    /**
     * The CRM chapters of the user guide, each section shown to whoever holds
     * every right it requires (see UserGuideCoverageTest).
     *
     * @return list<GuideSection>
     */
    private static function guideSections(): array
    {
        $fiches = 'Entreprises et interlocuteurs';
        $opportunities = 'Opportunités et pipeline';
        $quotes = 'Devis';
        $activities = 'Actions et agenda';
        $revenue = "Chiffre d'affaires et tableaux de bord";
        $data = 'Imports, exports et RGPD';

        return [
            new GuideSection('crm.fiches.read', $fiches, 'Consulter les entreprises et les interlocuteurs', 1, 'entreprises-et-interlocuteurs/consulter.md', [Permissions::FICHES_VIEW]),
            new GuideSection('crm.fiches.write', $fiches, 'Créer et modifier une fiche', 2, 'entreprises-et-interlocuteurs/creer-et-modifier.md', [Permissions::FICHES_UPDATE, Permissions::FICHES_VIEW]),
            new GuideSection('crm.fiches.trainings', $fiches, "Les formations d'intérêt", 3, 'entreprises-et-interlocuteurs/formations-d-interet.md', [Permissions::FICHES_UPDATE, Permissions::FICHES_VIEW]),
            new GuideSection('crm.fiches.brochures', $fiches, 'Envoyer une plaquette', 4, 'entreprises-et-interlocuteurs/envoyer-une-plaquette.md', [Permissions::FICHES_VIEW, Permissions::ACTIVITIES_UPDATE]),
            new GuideSection('crm.fiches.trash', $fiches, 'Supprimer et restaurer une fiche', 5, 'entreprises-et-interlocuteurs/supprimer-et-restaurer.md', [Permissions::FICHES_DELETE, Permissions::FICHES_VIEW]),
            new GuideSection('crm.fiches.merge', $fiches, 'Fusionner deux fiches en double', 6, 'entreprises-et-interlocuteurs/fusionner.md', [Permissions::MERGE, Permissions::FICHES_VIEW, Permissions::FICHES_UPDATE, Permissions::FICHES_DELETE]),

            new GuideSection('crm.opportunities.read', $opportunities, 'Suivre le pipeline et les opportunités', 1, 'opportunites/consulter.md', [Permissions::OPPORTUNITIES_VIEW]),
            new GuideSection('crm.opportunities.write', $opportunities, 'Créer une opportunité et la faire avancer', 2, 'opportunites/creer-et-faire-avancer.md', [Permissions::OPPORTUNITIES_UPDATE, Permissions::OPPORTUNITIES_VIEW]),
            new GuideSection('crm.opportunities.remove', $opportunities, 'Supprimer une opportunité', 3, 'opportunites/supprimer.md', [Permissions::OPPORTUNITIES_DELETE, Permissions::OPPORTUNITIES_VIEW]),

            new GuideSection('crm.quotes.read', $quotes, 'Consulter les devis', 1, 'devis/consulter.md', [Permissions::QUOTES_VIEW]),
            new GuideSection('crm.quotes.write', $quotes, 'Préparer, envoyer et relancer un devis', 2, 'devis/preparer-et-envoyer.md', [Permissions::QUOTES_UPDATE, Permissions::QUOTES_VIEW, Permissions::OPPORTUNITIES_VIEW]),
            new GuideSection('crm.quotes.answer', $quotes, 'Enregistrer la réponse du client', 3, 'devis/reponse-du-client.md', [Permissions::QUOTES_UPDATE, Permissions::QUOTES_VIEW]),
            new GuideSection('crm.quotes.remove', $quotes, 'Supprimer un brouillon de devis', 4, 'devis/supprimer-un-brouillon.md', [Permissions::QUOTES_DELETE, Permissions::QUOTES_VIEW]),

            new GuideSection('crm.activities.read', $activities, 'Vos actions commerciales et votre agenda', 1, 'actions/mes-actions.md', [Permissions::ACTIVITIES_VIEW], trainerOnly: false),
            new GuideSection('crm.activities.write', $activities, 'Noter, planifier et terminer une action', 2, 'actions/creer-et-terminer.md', [Permissions::ACTIVITIES_UPDATE, Permissions::ACTIVITIES_VIEW], trainerOnly: false),
            new GuideSection('crm.activities.report', $activities, 'Le compte rendu de rendez-vous', 3, 'actions/compte-rendu.md', [Permissions::ACTIVITIES_UPDATE, Permissions::ACTIVITIES_VIEW], trainerOnly: false),
            // A trainer-only reader (his own menu: no « Commercial », no « + Action ») has his follow-up calls instead.
            new GuideSection('crm.activities.trainer', $activities, 'Mes actions commerciales', 1, 'actions/mes-actions-formateur.md', [Permissions::ACTIVITIES_VIEW], trainerOnly: true),
            new GuideSection('crm.activities.remove', $activities, 'Supprimer une action', 4, 'actions/supprimer.md', [Permissions::ACTIVITIES_DELETE, Permissions::ACTIVITIES_VIEW, Permissions::FICHES_VIEW]),
            new GuideSection('crm.activities.team', $activities, "Les actions de l'équipe", 5, 'actions/equipe.md', [Permissions::ACTIVITIES_TEAM, Permissions::ACTIVITIES_VIEW]),

            new GuideSection('crm.revenue.read', $revenue, "Le chiffre d'affaires par DAS", 1, 'chiffre-d-affaires/chiffre-d-affaires.md', [Permissions::REVENUE_VIEW]),
            new GuideSection('crm.revenue.targets', $revenue, "Fixer les objectifs de chiffre d'affaires", 2, 'chiffre-d-affaires/objectifs.md', [Permissions::REVENUE_MANAGE, Permissions::REVENUE_VIEW]),
            new GuideSection('crm.dashboards', $revenue, 'Les tableaux de bord commerciaux', 3, 'chiffre-d-affaires/tableaux-de-bord.md', [Permissions::DASHBOARDS_VIEW]),
            new GuideSection('crm.partners', $revenue, 'Les partenaires : sous-traitants et revendeurs', 3, 'chiffre-d-affaires/partenaires.md', [Permissions::PARTNERS_VIEW]),
            new GuideSection('crm.partners.entry', $revenue, 'Saisir les formations et les mouvements des partenaires', 3, 'chiffre-d-affaires/partenaires-saisie.md', [Permissions::PARTNERS_MANAGE, Permissions::PARTNERS_VIEW]),
            new GuideSection('crm.partners.delete', $revenue, 'Supprimer une formation partenaire utilisée', 3, 'chiffre-d-affaires/partenaires-suppression.md', [Permissions::PARTNERS_DELETE, Permissions::PARTNERS_MANAGE]),
            new GuideSection('crm.settings', $revenue, 'Les réglages du CRM', 4, 'administration/reglages-crm.md', [Permissions::SETTINGS]),

            new GuideSection('crm.data.import', $data, 'Importer un fichier', 1, 'imports-exports-rgpd/importer.md', [Permissions::IMPORT]),
            new GuideSection('crm.data.export', $data, 'Exporter une liste vers Excel', 2, 'imports-exports-rgpd/exporter.md', [Permissions::EXPORT, Permissions::FICHES_VIEW]),
            new GuideSection('crm.data.gdpr', $data, 'Le RGPD : conservation, export et anonymisation', 3, 'imports-exports-rgpd/rgpd.md', [Permissions::GDPR]),
        ];
    }

    public static function registerLinkedData(): void
    {
        $except = fn (Builder $query, array $ids): Builder => $ids === [] ? $query : $query->whereKeyNot($ids);

        LinkedData::register('crm.affiliations', fn (Organisation|Person $fiche, array $ids): bool => $except(
            Affiliation::query()->where($fiche instanceof Organisation ? 'organisation_id' : 'person_id', $fiche->getKey()), $ids)->exists());
        LinkedData::register('crm.notes', fn (Organisation|Person $fiche, array $ids): bool => $except(
            Note::query()->where('notable_type', $fiche->getMorphClass())->where('notable_id', $fiche->getKey()), $ids)->exists());
        LinkedData::register('crm.attachments', fn (Organisation|Person $fiche, array $ids): bool => $except(
            Attachment::query()->where('notable_type', $fiche->getMorphClass())->where('notable_id', $fiche->getKey()), $ids)->exists());
        LinkedData::register('crm.opportunities', fn (Organisation|Person $fiche, array $ids): bool => $except(
            Opportunity::withTrashed()->where($fiche instanceof Organisation ? 'organisation_id' : 'person_id', $fiche->getKey()), $ids)->exists()
            || ($fiche instanceof Person && DB::table('opportunity_contacts')->where('person_id', $fiche->getKey())->exists()));
        LinkedData::register('crm.activities', fn (Organisation|Person $fiche, array $ids): bool => $except(
            Activity::withTrashed()->where($fiche instanceof Organisation ? 'organisation_id' : 'person_id', $fiche->getKey()), $ids)->exists());
        LinkedData::register('crm.partner_sales', fn (Organisation|Person $fiche, array $ids): bool => $except(
            PartnerSale::withTrashed()->where($fiche instanceof Organisation ? 'organisation_id' : 'person_id', $fiche->getKey()), $ids)->exists()
            || ($fiche instanceof Organisation && PartnerOffer::withTrashed()->where('organisation_id', $fiche->getKey())->exists()));
        // A quote names its account, its recipient (an interlocuteur too) and its beneficiaries.
        LinkedData::register('crm.quotes', fn (Organisation|Person $fiche, array $ids): bool => $except(
            $fiche instanceof Organisation
                ? Quote::withTrashed()->where('organisation_id', $fiche->getKey())
                : Quote::naming(Quote::withTrashed(), $fiche->id), $ids)->exists());
        // Brochures sent from the fiche, or to the person.
        LinkedData::register('crm.brochure_sendings', fn (Organisation|Person $fiche, array $ids): bool => $except(
            BrochureSending::query()->where(fn (Builder $q) => $fiche instanceof Organisation
                ? $q->where('organisation_id', $fiche->getKey())
                : $q->where('person_id', $fiche->getKey())->orWhere('recipient_person_id', $fiche->getKey())), $ids)->exists());
        LinkedData::register('crm.interest_trainings', fn (Organisation|Person $fiche, array $ids): bool => $except(
            FicheTraining::query()->where(FicheTrainings::column($fiche), $fiche->getKey()), $ids)->exists());
        LinkedData::register('crm.consents', fn (Organisation|Person $fiche, array $ids): bool => $fiche instanceof Person
            && $except(Consent::query()->where('person_id', $fiche->getKey()), $ids)->exists());
    }

    /**
     * A training on an opportunity or a quote (a trashed one too: its lines
     * stay), or of interest to a fiche, is in use: the catalogue refuses to delete it.
     */
    public static function registerTrainingUsage(): void
    {
        TrainingUsage::register('opportunities', fn (string $trainingId): bool => OpportunityTraining::query()->where('training_id', $trainingId)->exists());
        // « Formations d'intérêt » of an entreprise or a person.
        TrainingUsage::register('fiches', fn (string $trainingId): bool => FicheTrainings::uses($trainingId));
        // Lines of a trashed quote stay too.
        TrainingUsage::register('quotes', fn (string $trainingId): bool => QuoteLine::query()->where('training_id', $trainingId)->exists());
        // Partner offers, archived or trashed too.
        TrainingUsage::register('partner_offers', fn (string $trainingId): bool => PartnerOffer::withTrashed()->where('training_id', $trainingId)->exists());
        // A version sent with a quote or from a fiche stays downloadable from the history, its brochure trashed or not.
        Brochures::registerSentCheck('crm', fn (string $versionId): bool => DB::table('quote_brochures')->where('brochure_version_id', $versionId)->exists()
            || DB::table('brochure_sending_versions')->where('brochure_version_id', $versionId)->exists());
    }

    /**
     * Done actions are contacts (LastContact::recompute): those on the fiches
     * and on their opportunities. Trashed actions no longer count.
     */
    public static function registerContactSources(): void
    {
        LastContact::registerSource(function (string $subjectType, array $ids): ?CarbonInterface {
            $column = match ($subjectType) {
                (new Organisation)->getMorphClass() => 'organisation_id',
                (new Person)->getMorphClass() => 'person_id',
                default => null,
            };
            if ($column === null) {
                return null;
            }

            $latest = Activity::query()->whereNotNull('done_at')
                ->where(fn (Builder $q) => $q->whereIn($column, $ids)
                    ->orWhereIn('opportunity_id', DB::table('opportunities')->select('id')->whereIn($column, $ids)))
                ->max('done_at');

            return is_string($latest) ? CarbonImmutable::parse($latest) : null;
        });

        // A quote sent or reminded: a contact of its account and its recipient.
        LastContact::registerSource(function (string $subjectType, array $ids): ?CarbonInterface {
            $query = match ($subjectType) {
                (new Organisation)->getMorphClass() => Quote::query()->whereIn('organisation_id', $ids),
                (new Person)->getMorphClass() => Quote::query()->where(fn (Builder $q) => $q->whereIn('person_id', $ids)->orWhereIn('contact_person_id', $ids)),
                default => null,
            };
            if ($query === null) {
                return null;
            }

            $latest = $query->whereNotNull('sent_at')->toBase()
                ->selectRaw('max(greatest(sent_at, coalesce(reminded_at, sent_at))) as latest')->value('latest');

            return is_string($latest) ? CarbonImmutable::parse($latest) : null;
        });

        // A brochure sent from a fiche (or one of its opportunities): a contact of that fiche and of its recipient.
        LastContact::registerSource(function (string $subjectType, array $ids): ?CarbonInterface {
            $query = match ($subjectType) {
                (new Organisation)->getMorphClass() => BrochureSending::query()->whereIn('organisation_id', $ids),
                (new Person)->getMorphClass() => BrochureSending::query()->where(fn (Builder $q) => $q->whereIn('person_id', $ids)->orWhereIn('recipient_person_id', $ids)),
                default => null,
            };
            $latest = $query?->max('created_at');

            return is_string($latest) ? CarbonImmutable::parse($latest) : null;
        });
    }

    /**
     * Reference columns used by the CRM tables (an item in use cannot be
     * deleted). Public so tests can re-register after ReferenceUsage::flush().
     */
    public static function registerReferenceUsage(): void
    {
        ReferenceUsage::register(ReferenceList::LegalFormOrg, 'organisations', 'legal_form_id');
        ReferenceUsage::register(ReferenceList::Sector, 'organisations', 'sector_id');
        ReferenceUsage::register(ReferenceList::EstablishmentType, 'organisations', 'establishment_type_id');
        ReferenceUsage::register(ReferenceList::CompanySize, 'organisations', 'company_size_id');
        ReferenceUsage::register(ReferenceList::ContactOrigin, 'organisations', 'origin_id');
        ReferenceUsage::register(ReferenceList::Das, 'organisation_das', 'das_id');
        ReferenceUsage::register(ReferenceList::OrganisationType, 'organisation_types', 'type_id');
        ReferenceUsage::register(ReferenceList::Das, 'user_das', 'das_id');
        ReferenceUsage::register(ReferenceList::ProfessionalSituation, 'people', 'professional_situation_id');
        ReferenceUsage::register(ReferenceList::EducationLevel, 'people', 'education_level_id');
        ReferenceUsage::register(ReferenceList::FundingMode, 'people', 'funding_mode_id');
        ReferenceUsage::register(ReferenceList::ContactOrigin, 'people', 'origin_id');
        ReferenceUsage::register(ReferenceList::Das, 'person_das', 'das_id');
        ReferenceUsage::register(ReferenceList::DecisionRole, 'affiliations', 'decision_role_id');
        ReferenceUsage::register(ReferenceList::PipelineStage, 'opportunities', 'stage_id');
        ReferenceUsage::register(ReferenceList::PipelineStage, 'opportunity_stage_changes', 'from_stage_id');
        ReferenceUsage::register(ReferenceList::PipelineStage, 'opportunity_stage_changes', 'to_stage_id');
        ReferenceUsage::register(ReferenceList::TenderStage, 'opportunities', 'stage_id');
        ReferenceUsage::register(ReferenceList::TenderStage, 'opportunity_stage_changes', 'from_stage_id');
        ReferenceUsage::register(ReferenceList::TenderStage, 'opportunity_stage_changes', 'to_stage_id');
        ReferenceUsage::register(ReferenceList::LossReason, 'opportunity_stage_changes', 'loss_reason_id');
        ReferenceUsage::register(ReferenceList::Das, 'opportunities', 'das_id');
        ReferenceUsage::register(ReferenceList::Priority, 'opportunities', 'priority_id');
        ReferenceUsage::register(ReferenceList::FundingMode, 'opportunities', 'funding_mode_id');
        ReferenceUsage::register(ReferenceList::LossReason, 'opportunities', 'loss_reason_id');
        ReferenceUsage::register(ReferenceList::ActionType, 'activities', 'type_id');
        ReferenceUsage::register(ReferenceList::ActionResult, 'activities', 'result_id');
        ReferenceUsage::register(ReferenceList::Das, 'quote_lines', 'das_id');
        ReferenceUsage::register(ReferenceList::FundingMode, 'quotes', 'funding_mode_id');
        ReferenceUsage::register(ReferenceList::QuoteCancelReason, 'quotes', 'cancel_reason_id');
        ReferenceUsage::register(ReferenceList::Das, 'revenue_targets', 'das_id');
        ReferenceUsage::register(ReferenceList::Das, 'partner_offers', 'das_id');
        ReferenceUsage::register(ReferenceList::Das, 'partner_sales', 'das_id');
        ReferenceUsage::register(ReferenceList::PartnerUnit, 'partner_offers', 'unit_id');
    }
}
