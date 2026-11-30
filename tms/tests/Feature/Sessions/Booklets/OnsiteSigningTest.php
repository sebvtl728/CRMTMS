<?php

use App\Modules\Catalogue\Training;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainee of a training with the follow-up booklet, a séance in September 2026.
 *
 * @return array{0: Dossier, 1: Person, 2: string}
 */
function osTrainee(): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $session = plSession('2026-09-01', '2026-09-30');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    l2Enrol($dossier, $session, $person);

    return [$dossier, $person, "/livrets/{$dossier->id}/{$person->id}/mois/2026-09/apprenant"];
}

it('saves the learner\'s weeks, then has him sign on site', function () {
    [$dossier, $person, $url] = osTrainee();
    $this->actingAs(admin(true));

    $this->put($url, ['entries' => ['w1' => 'Cours de sauces', 'w2' => 'Pâtisserie']])->assertRedirect();
    $this->post("{$url}/signature", ['entries' => ['w2' => 'Pâtisserie fine'], 'drawing' => sigDrawing()], ['User-Agent' => 'Tablette'])->assertRedirect();

    $page = FollowUpPage::query()->where('dossier_id', $dossier->id)->where('person_id', $person->id)->firstOrFail();
    expect($page->entries)->toMatchArray(['w1' => 'Cours de sauces', 'w2' => 'Pâtisserie fine'])
        ->and($page->trainee_signed_at)->not->toBeNull()
        ->and($page->trainee_signer_name)->toBe('Léa Durand')
        ->and($page->trainee_link_id)->toBeNull()
        ->and($page->trainee_paper)->toBeFalse()
        ->and($page->trainee_agent)->toBe('Tablette');
    Storage::disk('local')->assertExists($page->trainee_signature_path);

    $this->get("/livrets/{$dossier->id}/{$person->id}")->assertInertia(fn (Assert $p) => $p
        ->where('months.0.learner.signed', 'on_site')
        ->where('months.0.learner.at', '15/10/2026')
        ->where('months.0.learner.entries.w1', 'Cours de sauces'));

    $this->post("{$url}/signature", ['drawing' => sigDrawing()])->assertStatus(409);
    $this->put($url, ['entries' => ['w1' => 'Réécrit']])->assertStatus(409);
    expect($page->fresh()->entries['w1'])->toBe('Cours de sauces');
});

it('tells an online and a paper signature apart from an on-site one', function () {
    [$dossier, $person] = osTrainee();
    FollowUpBooklets::signCentre($dossier->id, $person->id, '2026-09', ['signed_at' => now(), 'signature_path' => 's.png', 'signer_name' => 'Léa', 'ip' => '1.1.1.1', 'agent' => 'x', 'link_id' => (string) Str::uuid()]);
    $this->actingAs(admin(true));

    $this->get("/livrets/{$dossier->id}/{$person->id}")->assertInertia(fn (Assert $p) => $p->where('months.0.learner.signed', 'online'));

    FollowUpPage::query()->update(['trainee_signed_at' => null, 'trainee_paper' => true]);
    $this->get("/livrets/{$dossier->id}/{$person->id}")->assertInertia(fn (Assert $p) => $p->where('months.0.learner.signed', 'paper'));
    $this->post("/livrets/{$dossier->id}/{$person->id}/mois/2026-09/apprenant/signature", ['drawing' => sigDrawing()])->assertStatus(409);
});

it('refuses an empty drawing, a reader out of scope and a booklet without centre part', function () {
    [$dossier, $person, $url] = osTrainee();
    $admin = admin(true);
    $this->actingAs($admin);

    $this->postJson("{$url}/signature", ['drawing' => sigDrawing(blank: true)])
        ->assertStatus(422)->assertJsonValidationErrors(['drawing' => SignatureDrawing::MESSAGE]);
    $this->postJson("{$url}/signature", ['drawing' => 'data:image/png;base64,AAAA'])->assertStatus(422);
    $this->postJson("{$url}/signature", [])->assertStatus(422)->assertJsonValidationErrors('drawing');
    // A saved page keeps the booklet reachable (read only) once the training is unticked below.
    FollowUpBooklets::saveCentreObservations($dossier->id, $person->id, '2026-09', ['w1' => 'Bien'], $admin);

    $this->actingAs(l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Own]))->put($url, ['entries' => []])->assertNotFound();
    $this->post("{$url}/signature", ['drawing' => sigDrawing()])->assertNotFound();

    Training::query()->update(['follow_up_booklet' => false]);
    $this->actingAs($admin)->put($url, ['entries' => ['w1' => 'x']])->assertStatus(409);
    $this->post("{$url}/signature", ['drawing' => sigDrawing()])->assertStatus(409);
});

it('lets the learner type and sign after the trainer visaed the month (the visa freezes the trainer part only)', function () {
    [$dossier, $person, $url] = osTrainee();
    $this->actingAs($admin = admin(true));
    FollowUpBooklets::centreVisa($dossier->id, $person->id, '2026-09', $admin);

    $this->put($url, ['entries' => ['w1' => 'Après le visa']])->assertRedirect();
    $this->post("{$url}/signature", ['entries' => ['w1' => 'Après le visa'], 'drawing' => sigDrawing()])->assertRedirect();

    $page = FollowUpPage::query()->sole();
    expect($page->trainee_signed_at)->not->toBeNull()
        ->and($page->entries['w1'])->toBe('Après le visa')
        ->and($page->visa_at)->not->toBeNull();
});
