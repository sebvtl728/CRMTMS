<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\DossierCreation;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\CustomFields\CustomFieldDefinitions;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Public\EntryFacts;
use App\Modules\Sessions\Public\SessionLookup;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
});

function efSession(): TrainingSession
{
    return app(SessionWriter::class)->create([
        'training_id' => adTraining()->id, 'kind' => 'inter', 'organisation_id' => null,
        'starts_on' => '2027-01-04', 'ends_on' => '2027-06-30', 'planned_hours' => '', 'location_kind' => 'remote',
        'location_text' => null, 'capacity' => 10, 'responsible_user_id' => null, 'status' => 'planned', 'notes' => null,
    ]);
}

/** An admitted candidature, its company dossier made with an enrolment in $session. */
function efAdmitted(TrainingSession $session, array $data = []): Candidature
{
    $c = adCandidature(['person_id' => adPerson('Durand '.Str::random(4), ['is_individual' => true])->id, 'target_session_id' => $session->id, ...$data]);
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());
    $c = $c->fresh();
    $employer = Organisation::query()->create(['name' => 'Hôtel du Parc '.Str::random(4)]);
    app(DossierCreation::class)->create($c, [...app(DossierCreation::class)->defaults($c), 'account' => ['type' => 'organisation', 'id' => $employer->id]], admin());

    return $c->fresh();
}

it('gives the entry facts of the candidature to its trainee only', function () {
    $nir = app(CustomFieldDefinitions::class)->create('candidature', ['label' => 'N° de sécurité sociale', 'type' => 'nir']);
    $session = efSession();
    $c = efAdmitted($session, ['france_travail_id' => '1234567A', 'rqth' => true, 'custom_values' => [$nir->id => '1 85 05 78 006 084 91']]);
    $mine = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();
    $dossier = Dossier::query()->findOrFail($c->dossier_id);
    $other = app(Enrolments::class)->enrol($dossier, $dossier->lines()->firstOrFail(), $session, adPerson('Martin')->id);
    $blank = efAdmitted($session);
    $blankEnrolment = Enrolment::query()->where('dossier_id', $blank->dossier_id)->firstOrFail();

    $facts = EntryFacts::forEnrolments([$mine->id, $other->id, $blankEnrolment->id]);

    expect(array_keys($facts))->toEqualCanonicalizing([$mine->id, $blankEnrolment->id])
        ->and($facts[$mine->id])->toBe(['france_travail_id' => '1234567A', 'rqth' => true, 'nir' => '1850578006084', 'situation' => []])
        ->and($facts[$blankEnrolment->id])->toBe(['france_travail_id' => null, 'rqth' => false, 'nir' => null, 'situation' => []]);
});

it('gives the situation at entry of the candidature, answered values only', function () {
    $domain = ReferenceItem::query()->where('list', ReferenceList::RegionProfessionalDomain->value)->orderBy('position')->firstOrFail();
    $c = efAdmitted(efSession(), ['france_travail_registered' => true, 'france_travail_registered_on' => '2026-06-01', 'rsa_beneficiary' => false,
        'last_job_title' => 'Commis', 'contract_end_year' => 2025, 'professional_domain_id' => $domain->id]);
    $mine = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();

    expect(EntryFacts::forEnrolments([$mine->id])[$mine->id]['situation'])->toBe([
        'france_travail_registered' => true, 'france_travail_registered_on' => '2026-06-01', 'rsa_beneficiary' => false,
        'last_job_title' => 'Commis', 'contract_end_year' => 2025, 'professional_domain_id' => $domain->id,
    ]);
});

it('reads entry facts in a fixed number of queries', function () {
    app(CustomFieldDefinitions::class)->create('candidature', ['label' => 'NIR', 'type' => 'nir']);
    $session = efSession();
    $ids = collect(range(1, 5))->map(fn () => Enrolment::query()->where('dossier_id', efAdmitted($session)->dossier_id)->firstOrFail()->id)->all();

    DB::enableQueryLog();
    EntryFacts::forEnrolments(array_slice($ids, 0, 2));
    $two = count(DB::getQueryLog());
    DB::flushQueryLog();
    EntryFacts::forEnrolments($ids);

    expect(count(DB::getQueryLog()))->toBe($two)->toBeLessThanOrEqual(4)
        ->and(EntryFacts::forEnrolments([]))->toBe([]);
});

it('tells nothing without a provider', function () {
    app()->forgetInstance(EntryFacts::class);
    $c = efAdmitted(efSession(), ['rqth' => true]);

    expect(EntryFacts::forEnrolments([Enrolment::query()->where('dossier_id', $c->dossier_id)->firstOrFail()->id]))->toBe([]);
});

it('tells who may update a dossier', function () {
    $c = efAdmitted(efSession());

    expect(SessionLookup::canUpdateDossier(adUser([SessionsPermissions::DOSSIERS_VIEW => AccessScope::All, SessionsPermissions::DOSSIERS_UPDATE => AccessScope::All]), (string) $c->dossier_id))->toBeTrue()
        ->and(SessionLookup::canUpdateDossier(adUser([SessionsPermissions::DOSSIERS_VIEW => AccessScope::All]), (string) $c->dossier_id))->toBeFalse();
});
