<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\EntryReview;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Catalogue\RegionDataTrainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Trainees;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Paris'));
});

const RD_NIR = '1850578006084';

function rdItem(ReferenceList $list): ReferenceItem
{
    return ReferenceItem::query()->where('list', $list->value)->where('is_active', true)->orderBy('position')->firstOrFail();
}

/** The « Votre situation » part of the form, as the candidate fills it. */
function rdRegion(array $over = []): array
{
    return [
        'birth_name' => 'Dupont', 'nationality' => '250', 'birth_country' => '250', 'birth_place' => 'Nantes', 'birth_insee_code' => '44109',
        'nir' => '1 85 05 78 006 084 91',
        'france_travail_registered' => true, 'france_travail_registered_on' => '2026-06-01', 'rsa_beneficiary' => false,
        'last_job_title' => 'Commis de cuisine', 'contract_end_year' => '2025',
        'professional_domain_id' => rdItem(ReferenceList::RegionProfessionalDomain)->id,
        ...$over,
    ];
}

function rdAsking(): InfoMeeting
{
    $training = adTraining();
    $training->update(['asks_region_data' => true]);

    return imMeeting([$training]);
}

it('shows « Votre situation » only for a meeting whose trainings ask the Région data', function () {
    $plain = imMeeting([adTraining('CAP Pâtisserie', 'RNCP36005')]);
    $plain->forceFill(['token_hash' => hash('sha256', $t1 = str_repeat('P', 40)), 'token_encrypted' => $t1])->save();
    $this->get("/info-collective/{$t1}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('form.region', null));

    $asking = rdAsking();
    $asking->forceFill(['token_hash' => hash('sha256', $t2 = str_repeat('R', 40)), 'token_encrypted' => $t2])->save();
    $this->get("/info-collective/{$t2}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('form.region.lists.region_professional_domain')
        ->has('form.region.countries'));

    // Not asked: whatever is sent under « region » is dropped.
    $entry = irEntry($plain, ['region' => rdRegion()]);
    expect($entry->data)->not->toHaveKey('region');
});

it('keeps the situation in the encrypted record, all optional, checked as on the candidature', function () {
    $meeting = rdAsking();

    $entry = irEntry($meeting, ['region' => rdRegion()]);
    expect($entry->data['region'])->toMatchArray(['birth_name' => 'Dupont', 'nir' => RD_NIR, 'france_travail_registered' => true,
        'rsa_beneficiary' => false, 'contract_end_year' => 2025, 'last_job_title' => 'Commis de cuisine'])
        ->and(irEntry($meeting)->data['region'] ?? [])->toBe([]);

    foreach ([['nir' => '123'], ['birth_country' => '999'], ['france_travail_registered_on' => '2027-01-01'], ['last_class_id' => rdItem(ReferenceList::RegionCertification)->id]] as $bad) {
        try {
            irEntry($meeting, ['region' => rdRegion($bad)]);
            $this->fail('ValidationException attendue');
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey('region.'.array_key_first($bad));
        }
    }
});

it('writes the identity on the new person and the situation on each candidature at validation', function () {
    $meeting = rdAsking();
    $entry = irEntry($meeting, ['region' => rdRegion()]);

    app(EntryReview::class)->validate($entry, ['person_id' => null], admin(twoFactor: true));

    $person = Person::query()->where('last_name', 'Martin')->sole();
    expect(app(Trainees::class)->identities([$person->id])[$person->id])->toMatchArray([
        'birth_name' => 'Dupont', 'nationality' => '250', 'birth_place' => 'Nantes', 'birth_insee_code' => '44109', 'nir' => RD_NIR,
    ]);
    $c = Candidature::query()->where('person_id', $person->id)->sole();
    expect($c->france_travail_registered)->toBeTrue()
        ->and($c->france_travail_registered_on->toDateString())->toBe('2026-06-01')
        ->and($c->rsa_beneficiary)->toBeFalse()
        ->and($c->contract_end_year)->toBe(2025)
        ->and($c->professional_domain_id)->toBe(rdItem(ReferenceList::RegionProfessionalDomain)->id);
});

it('fills only what is empty on an existing person and an open candidature', function () {
    $meeting = rdAsking();
    $person = Person::query()->create(['last_name' => 'Martin', 'first_name' => 'Léa', 'birth_date' => '2001-04-03', 'email' => 'lea.martin@example.test',
        'is_individual' => true, 'birth_name' => 'Durand']);
    $open = adCandidature(['person_id' => $person->id, 'training_id' => $meeting->trainingIds()[0], 'last_job_title' => 'Plongeur']);
    $entry = irEntry($meeting, ['region' => rdRegion()]);

    app(EntryReview::class)->validate($entry, ['person_id' => $person->id], admin(twoFactor: true));

    expect(app(Trainees::class)->identities([$person->id])[$person->id])->toMatchArray(['birth_name' => 'Durand', 'birth_place' => 'Nantes', 'nir' => RD_NIR])
        ->and($open->fresh()->last_job_title)->toBe('Plongeur')
        ->and($open->fresh()->france_travail_registered)->toBeTrue();
});

it('shows the situation typed to the reviewer, the NIR as « renseigné »', function () {
    $meeting = rdAsking();
    $entry = irEntry($meeting, ['region' => rdRegion()]);

    $rows = app(EntryReview::class)->preview($entry, null, admin(twoFactor: true))['entry']['region_rows'];
    $byLabel = array_column($rows, 'value', 'label');
    expect($byLabel['N° de sécurité sociale'])->toBe('renseigné')
        ->and($byLabel['Nom de naissance'])->toBe('Dupont')
        ->and($byLabel['Inscrit(e) à France Travail'])->toBe('Oui')
        ->and($byLabel['Domaine de la plus longue expérience professionnelle'])->toBe(rdItem(ReferenceList::RegionProfessionalDomain)->label)
        ->and(json_encode($rows))->not->toContain(RD_NIR);
});

it('prefills the personal form with the identity and the situation known, never the NIR', function () {
    $meeting = rdAsking();
    $person = adPerson('Durand', ['birth_name' => 'Petit', 'nationality' => '250', 'nir' => RD_NIR]);
    $c = adCandidature(['person_id' => $person->id, 'info_meeting_id' => $meeting->id, 'positioning_received_on' => null, 'last_job_title' => 'Commis', 'rsa_beneficiary' => true]);
    $this->actingAs(admin(twoFactor: true));
    $url = $this->getJson("/admissions/infos-collectives/{$meeting->id}/registrations/{$c->id}/invitation")->assertOk()->json('url');
    auth()->logout();

    $this->get('/info-collective/fiche/'.substr((string) $url, -40))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('prefill.region.birth_name', 'Petit')
        ->where('prefill.region.nationality', '250')
        ->where('prefill.region.last_job_title', 'Commis')
        ->where('prefill.region.rsa_beneficiary', true)
        ->where('prefill.region.nir', ''));
});

it('requires the Région answers of the notice once the candidate ticks a training funded by the Région', function () {
    $funded = adTraining();
    $other = adTraining('CAP Pâtisserie', 'RNCP36005');
    RegionDataTrainings::register('test.region', fn () => [$funded->id]);
    $meeting = imMeeting([$funded, $other]);
    $meeting->forceFill(['token_hash' => hash('sha256', $t = str_repeat('F', 40)), 'token_encrypted' => $t])->save();

    $this->get("/info-collective/{$t}")->assertInertia(fn (Assert $p) => $p->where('form.region.required_for', [$funded->id]));

    // Another training only: still optional.
    expect(irEntry($meeting, ['training_ids' => [$other->id]])->data['region'] ?? [])->toBe([]);

    try {
        irEntry($meeting, ['training_ids' => [$funded->id], 'region' => ['birth_name' => 'Dupont']]);
        $this->fail('ValidationException attendue');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain('region.nationality', 'region.france_travail_registered', 'region.are_beneficiary',
            'region.other_allowance_beneficiary', 'region.rsa_beneficiary', 'region.aah_beneficiary', 'region.recent_school_leaver',
            'region.last_class_id', 'region.certification_id', 'region.certification_level_id', 'region.socio_category_id')
            ->and($e->errors()['region.nationality'][0])->toBe('Renseignement demandé pour une formation financée par la Région.');
    }

    $complete = rdRegion([
        'france_travail_registered' => false, 'france_travail_registered_on' => null, 'are_beneficiary' => false, 'other_allowance_beneficiary' => false,
        'aah_beneficiary' => false, 'recent_school_leaver' => false,
        'last_class_id' => rdItem(ReferenceList::RegionLastClass)->id,
        'certification_id' => rdItem(ReferenceList::RegionCertification)->id,
        'certification_level_id' => rdItem(ReferenceList::RegionSchoolLevel)->id,
        'socio_category_id' => rdItem(ReferenceList::RegionSocioCategory)->id,
    ]);
    expect(irEntry($meeting, ['training_ids' => [$funded->id], 'region' => $complete])->data['region']['rsa_beneficiary'])->toBeFalse();
});
