<?php

use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Crm\Gdpr\Anonymiser;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CompanyAutomation;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\FollowUpVisits;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    Queue::fake();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * An apprentice (minor: born 01/01/2010) with an e-mail, tutor Paul Martin,
 * legal representative Marc Durand, contract from 01/09/2026 to 31/08/2027.
 *
 * @return array{0: Dossier, 1: Person, 2: Person}
 */
function vsApprentice(): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea.durand@example.test', 'birth_date' => '2010-01-01']);
    l2Enrol($dossier, plSession('2026-09-01', '2026-10-31'), $person);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']);
    fbContract($dossier, $person->id, '2026-09-01', '2027-08-31', $tutor->id, $training->id,
        ['legal_first_name' => 'Marc', 'legal_last_name' => 'Durand', 'legal_email' => 'marc.durand@example.test']);

    return [$dossier, $person, $tutor];
}

it('signs a visit on site (tutor, then the apprentice) and freezes it', function () {
    [$dossier, $person, $tutor] = vsApprentice();
    $manager = admin(true);
    $visit = FollowUpVisits::create($dossier->id, $person->id, ['visited_on' => '2026-10-02', 'points' => 'Bonne intégration'], $manager);
    $url = "/livrets/{$dossier->id}/{$person->id}/visites/{$visit->id}/signature";

    $this->actingAs($manager)->post("{$url}/tutor", ['drawing' => sigDrawing(true)])->assertSessionHasErrors('drawing');
    $this->actingAs($manager)->post("{$url}/tutor", ['drawing' => sigDrawing()])->assertRedirect();
    $this->actingAs($manager)->post("{$url}/tutor", ['drawing' => sigDrawing()])->assertStatus(409);

    $visit = $visit->fresh();
    expect($visit->tutor_signed_at)->not->toBeNull()->and($visit->tutor_signer_name)->toBe('Paul Martin')
        ->and($visit->tutor_person_id)->toBe($tutor->id)
        ->and(Storage::disk('local')->exists($visit->tutor_signature_path))->toBeTrue();
    $listed = FollowUpVisits::list($dossier->id, $person->id)[0];
    expect($listed['signed'])->toBeTrue()->and($listed['tutor']['name'])->toBe('Paul Martin')->and($listed['trainee'])->toBeNull();

    // A signed visit no longer changes, nor goes.
    $this->actingAs($manager)->put("/livrets/{$dossier->id}/{$person->id}/visites/{$visit->id}", ['visited_on' => '2026-10-03', 'points' => 'Autre'])->assertStatus(409);
    $this->actingAs($manager)->delete("/livrets/{$dossier->id}/{$person->id}/visites/{$visit->id}")->assertStatus(409);
    expect($visit->fresh()->points)->toBe('Bonne intégration')->and($visit->fresh()->deleted_at)->toBeNull();

    // The apprentice, when he is there.
    $this->actingAs($manager)->post("{$url}/trainee", ['drawing' => sigDrawing()])->assertRedirect();
    expect($visit->fresh()->trainee_signer_name)->toBe('Léa Durand');
});

it('wipes the visit signatures with the apprentice, the tutor\'s with the tutor', function () {
    [$dossier, $person, $tutor] = vsApprentice();
    $manager = plManager();
    $visit = FollowUpVisits::create($dossier->id, $person->id, ['visited_on' => '2026-10-02', 'points' => 'Bonne intégration'], $manager);
    $png = base64_decode(substr(sigDrawing(), 22));
    FollowUpVisits::sign($dossier->id, $person->id, $visit->id, FollowUpVisits::TUTOR, $png, $manager);
    FollowUpVisits::sign($dossier->id, $person->id, $visit->id, FollowUpVisits::TRAINEE, $png, $manager);
    $paths = [$visit->fresh()->tutor_signature_path, $visit->fresh()->trainee_signature_path];

    app(Anonymiser::class)->anonymise($tutor, 'manual');
    $visit = FollowUpVisit::query()->findOrFail($visit->id);
    expect($visit->tutor_signer_name)->toBeNull()->and($visit->tutor_signature_path)->toBeNull()
        ->and($visit->tutor_signed_at)->not->toBeNull()->and($visit->trainee_signer_name)->toBe('Léa Durand')
        ->and(Storage::disk('local')->exists($paths[0]))->toBeFalse();

    app(Anonymiser::class)->anonymise($person, 'manual');
    expect(FollowUpVisit::query()->findOrFail($visit->id)->trainee_signature_path)->toBeNull()
        ->and(Storage::disk('local')->exists($paths[1]))->toBeFalse();
});

it('sends the legal representative his link for a month the apprentice signed on paper, and reminds him', function () {
    [$dossier, $person] = vsApprentice();
    AutomationSettings::save(['booklet' => true]);
    CompanyPages::page($dossier->id, $person->id, '2026-09')->forceFill(['trainee_paper' => true])->save();
    expect(CompanyPages::months($dossier->id, $person->id)[1]['legal_required'])->toBeTrue();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-16 07:15', 'Europe/Paris'));
    app(CompanyAutomation::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay());
    $legal = FollowUpLink::query()->where('signer', FollowUpLink::LEGAL)->sole();
    expect($legal->email)->toBe('marc.durand@example.test');

    // Not twice, then J+7.
    app(CompanyAutomation::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay());
    expect(FollowUpLink::query()->where('signer', FollowUpLink::LEGAL)->count())->toBe(1);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-23 07:15', 'Europe/Paris'));
    app(CompanyAutomation::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay());
    expect(FollowUpLink::query()->where('signer', FollowUpLink::LEGAL)->count())->toBe(2);
});
