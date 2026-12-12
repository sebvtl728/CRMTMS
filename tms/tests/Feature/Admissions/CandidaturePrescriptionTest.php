<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Admissions\Candidatures\DossierCreation;
use App\Modules\Admissions\Gdpr\CandidatureAnonymisation;
use App\Modules\Admissions\Gdpr\PersonCandidaturesExport;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\Enrolments;
use App\Modules\Sessions\Public\Prescriptions;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
});

function prSession(): TrainingSession
{
    return app(SessionWriter::class)->create([
        'training_id' => adTraining()->id, 'kind' => 'inter', 'organisation_id' => null,
        'starts_on' => '2027-01-04', 'ends_on' => '2027-06-30', 'planned_hours' => '', 'location_kind' => 'remote',
        'location_text' => null, 'capacity' => 10, 'responsible_user_id' => null, 'status' => 'planned', 'notes' => null,
    ]);
}

/** An admitted candidature of $prescriber, its dossier made with an enrolment in $session. */
function prOriented(TrainingSession $session, ?Organisation $prescriber, array $data = []): Candidature
{
    $c = adCandidature(['person_id' => adPerson('Durand '.Str::random(4), ['is_individual' => true])->id,
        'target_session_id' => $session->id, 'prescriber_organisation_id' => $prescriber?->id, ...$data]);
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());
    $c = $c->fresh();
    // A company dossier: it may enrol other trainees.
    $employer = Organisation::query()->create(['name' => 'Hôtel du Parc '.Str::random(4)]);
    app(DossierCreation::class)->create($c, [...app(DossierCreation::class)->defaults($c), 'account' => ['type' => 'organisation', 'id' => $employer->id]], admin());

    return $c->fresh();
}

it('records the prescription number and date with the prescriber', function () {
    $ft = Organisation::query()->create(['name' => 'France Travail Lyon']);
    $c = adCandidature(['person_id' => adPerson()->id, 'prescriber_organisation_id' => $ft->id]);
    $writer = app(CandidatureWriter::class);

    $writer->update($c, ['prescription_number' => 'PRE-2026-0042', 'prescribed_on' => '2026-12-01'], admin());
    expect($c->fresh()->prescription_number)->toBe('PRE-2026-0042')
        ->and($c->fresh()->prescribed_on->toDateString())->toBe('2026-12-01');

    expect(fn () => $writer->update($c->fresh(), ['prescribed_on' => '2026-12-13'], admin()))
        ->toThrow(ValidationException::class, 'La date de prescription ne peut pas être dans le futur.');
    expect(fn () => $writer->update($c->fresh(), ['prescription_number' => str_repeat('9', 51)], admin()))->toThrow(ValidationException::class);
});

it('refuses a prescription number or date without prescriber', function () {
    $c = adCandidature(['person_id' => adPerson()->id]);

    expect(fn () => app(CandidatureWriter::class)->update($c, ['prescription_number' => 'PRE-1'], admin()))
        ->toThrow(ValidationException::class, 'Choisissez d\'abord le prescripteur.');
    expect(fn () => app(CandidatureWriter::class)->update($c, ['prescribed_on' => '2026-12-01'], admin()))
        ->toThrow(ValidationException::class, 'Choisissez d\'abord le prescripteur.');
});

it('tells the prescription of the trainee of the candidature only, in a fixed number of queries', function () {
    $session = prSession();
    $ft = Organisation::query()->create(['name' => 'France Travail Lyon']);
    $c = prOriented($session, $ft, ['prescription_number' => 'PRE-1', 'prescribed_on' => '2026-12-01']);
    $mine = Enrolment::query()->where('dossier_id', $c->dossier_id)->where('person_id', $c->person_id)->firstOrFail();
    // A second trainee in the same dossier: not oriented by this candidature.
    $dossier = Dossier::query()->findOrFail($c->dossier_id);
    $other = app(Enrolments::class)->enrol($dossier, $dossier->lines()->firstOrFail(), $session, adPerson('Martin')->id);
    $none = Enrolment::query()->where('dossier_id', prOriented($session, null)->dossier_id)->firstOrFail();

    DB::enableQueryLog();
    $found = Prescriptions::forEnrolments([$mine->id, $other->id, $none->id]);
    $one = count(DB::getQueryLog());
    DB::flushQueryLog();
    $c2 = prOriented($session, $ft);
    $mine2 = Enrolment::query()->where('dossier_id', $c2->dossier_id)->firstOrFail();
    DB::flushQueryLog();
    Prescriptions::forEnrolments([$mine->id, $other->id, $none->id, $mine2->id]);
    expect(count(DB::getQueryLog()))->toBe($one)->toBeLessThanOrEqual(3);
    DB::disableQueryLog();

    expect(array_keys($found))->toBe([$mine->id])
        ->and($found[$mine->id])->toBe(['prescriber_id' => $ft->id, 'prescriber_label' => 'France Travail Lyon', 'number' => 'PRE-1', 'prescribed_on' => '2026-12-01']);

    // A candidature in the trash tells nothing.
    $c->delete();
    expect(Prescriptions::forEnrolments([$mine->id]))->toBe([]);
});

it('clears the prescription number and date when the candidature is anonymised', function () {
    $ft = Organisation::query()->create(['name' => 'France Travail Lyon']);
    $c = adCandidature(['person_id' => adPerson()->id, 'prescriber_organisation_id' => $ft->id, 'prescription_number' => 'PRE-1', 'prescribed_on' => '2026-12-01']);

    app(CandidatureAnonymisation::class)->anonymise($c);

    expect($c->fresh()->prescription_number)->toBeNull()->and($c->fresh()->prescribed_on)->toBeNull();
});

it('shows the prescription on the candidature page and in the candidature block of the dossier', function () {
    $ft = Organisation::query()->create(['name' => 'France Travail Lyon']);
    $c = prOriented(prSession(), $ft, ['prescription_number' => 'PRE-1', 'prescribed_on' => '2026-12-01']);
    $this->actingAs(admin(twoFactor: true));

    $this->get("/admissions/candidatures/{$c->id}")->assertInertia(fn ($p) => $p
        ->where('candidature.prescriber.label', 'France Travail Lyon')
        ->where('candidature.prescription_number', 'PRE-1')->where('candidature.prescribed_on', '2026-12-01'));
    $this->get("/dossiers/{$c->dossier_id}")->assertInertia(fn ($p) => $p
        ->where('blocks', fn ($blocks) => collect($blocks)->contains(fn ($b) => $b['title'] === 'Candidature'
            && str_contains($b['rows'][0]['subtitle'], 'orienté(e) par France Travail Lyon, prescription n° PRE-1 du 01/12/2026'))));
});

it('gives the prescription in the RGPD export of the candidate', function () {
    $ft = Organisation::query()->create(['name' => 'France Travail Lyon']);
    $c = prOriented(prSession(), $ft, ['prescription_number' => 'PRE-7', 'prescribed_on' => '2026-12-01']);

    expect(PersonCandidaturesExport::for($c->person_id)['candidatures'][0])
        ->toMatchArray(['prescripteur' => 'France Travail Lyon', 'numero_prescription' => 'PRE-7', 'date_prescription' => '2026-12-01']);
});
