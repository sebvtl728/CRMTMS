<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\Opening\GroupOpening;
use App\Modules\Sessions\Booklets\Opening\SendOpeningCopy;
use App\Modules\Sessions\Booklets\Opening\SendOpeningLink;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/signing.php';
require_once __DIR__.'/../Support/journal.php';
require_once __DIR__.'/../../Admissions/Support/opening.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    Mail::fake();
    Queue::fake();
    Company::factory()->default()->create(['name' => 'CAP FORMATION']);
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    Http::fake(['gotenberg:3000/*' => Http::response('%PDF-1.7 ouverture', 200, ['Content-Type' => 'application/pdf'])]);
    ['session' => $this->session, 'training' => $this->training, 'enrolments' => $this->enrolments] = sjGroup(['Adam', 'Blanc', 'Carré']);
    Person::query()->whereKey(array_column($this->enrolments, 'person_id'))->update(['birth_date' => '2000-01-01']);
    foreach ($this->enrolments as $i => $e) {
        // The last one has no address.
        Person::query()->whereKey($e->person_id)->update(['email' => $i === 2 ? null : "stagiaire{$i}@example.test"]);
    }
    app(BookletTemplates::class)->save(null, ['kind' => 'centre', 'name' => 'FLE', 'team' => [], 'training_ids' => [$this->training->id], 'das_ids' => [], 'parts' => [
        ...TemplateParts::defaults(BookletKind::Centre),
        ['type' => 'commitment', 'title' => 'Engagement', 'enabled' => true, 'body' => '{stagiaire} s\'engage.', 'signers' => ['trainee']],
    ]], admin());
    $this->actingAs($this->by = admin(twoFactor: true));
    $this->url = "/livrets/sessions/{$this->session->id}/ouverture";
});

function goStates(): array
{
    return array_column(app(GroupOpening::class)->rows(test()->by, test()->session), 'state', 'name');
}

it('offers the opening of the group from the list filtered by its session, and tells what is missing', function () {
    $this->get("/livrets?session={$this->session->id}")->assertInertia(fn (Assert $p) => $p->where('opening_href', $this->url));
    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('sessions/booklets/opening')->has('rows', 3)
        ->where('rows.0.state', 'to_send')->where('rows.0.signers.0.missing', null)->where('rows.2.signers.0.missing', 'Ajoutez son e-mail sur sa fiche.'));

    // A template which asks nothing offers nothing.
    app(BookletTemplates::class)->archive(app(BookletTemplates::class)->forTraining($this->training->id, BookletKind::Centre));
    $this->get("/livrets?session={$this->session->id}")->assertInertia(fn (Assert $p) => $p->where('opening_href', null));
});

it('sends to everyone who has an address, once, and tells who was left', function () {
    $this->from($this->url)->post($this->url.'/envoyer')->assertRedirect($this->url)->assertSessionHas('error', fn (string $m) => str_contains($m, '2 liens envoyés.') && str_contains($m, 'Carré') && str_contains($m, 'Ajoutez son e-mail'));
    Queue::assertPushed(SendOpeningLink::class, 2);
    expect(array_values(goStates()))->toBe(['pending', 'pending', 'to_send']);
    $hashes = Commitment::query()->orderBy('id')->pluck('token_hash')->all();

    // The links already sent keep working.
    $this->post($this->url.'/envoyer');
    Queue::assertPushed(SendOpeningLink::class, 2);
    expect(Commitment::query()->orderBy('id')->pluck('token_hash')->all())->toBe($hashes)->and(FollowUpBooklet::query()->count())->toBe(2);
});

it('signs one after the other without showing one to the next, then visas the ready ones', function () {
    $page = $this->get($this->url.'/signer')->assertOk()->assertInertia(fn (Assert $p) => $p->component('sessions/booklets/opening-sign')->has('waiting', 3));
    expect(array_keys($page->viewData('page')['props']['waiting'][0]))->toBe(['dossier_id', 'person_id', 'name']);

    foreach ([$this->enrolments[0], $this->enrolments[2]] as $e) {
        $read = $this->getJson("{$this->url}/signer/{$e->dossier_id}/{$e->person_id}")->assertOk()->json();
        expect($read['documents'])->toHaveCount(1);
        $this->postJson("{$this->url}/signer/{$e->dossier_id}/{$e->person_id}", ['approved' => [], 'hash' => $read['hash'], 'drawing' => sigDrawing()])->assertUnprocessable();
        $this->postJson("{$this->url}/signer/{$e->dossier_id}/{$e->person_id}", ['approved' => array_column($read['documents'], 'id'), 'hash' => $read['hash'], 'drawing' => sigDrawing()])->assertCreated();
        $this->getJson("{$this->url}/signer/{$e->dossier_id}/{$e->person_id}")->assertStatus(409);
    }
    expect(array_values(goStates()))->toBe(['ready', 'to_send', 'ready']);

    $this->post($this->url.'/visa')->assertSessionHas('success', '2 ouvertures visées.');
    expect(array_values(goStates()))->toBe(['visaed', 'to_send', 'visaed']);
    Queue::assertPushed(SendOpeningCopy::class, 1);
    $this->flushSession();
    $this->actingAs($this->by)->post($this->url.'/visa')->assertSessionHas('error', 'Aucune ouverture prête à viser.');
});

it('leaves the apprentices to their own booklet, and refuses who is out of the session or of the reach', function () {
    $apprentice = $this->enrolments[1];
    Paperwork::registerAlternance(fn (string $id) => $id === $apprentice->dossier_id ? ['apprentice_person_id' => $apprentice->person_id, 'training_id' => null, 'starts_on' => '2026-10-01', 'ends_on' => '2027-09-30'] : null);
    Paperwork::registerAlternanceMany(fn (array $ids) => in_array($apprentice->dossier_id, $ids, true)
        ? [$apprentice->dossier_id => ['apprentice_person_id' => $apprentice->person_id, 'training_id' => null, 'starts_on' => '2026-10-01', 'ends_on' => '2027-09-30']] : []);
    Paperwork::registerAlternanceApprentices(fn (array $ids) => in_array($apprentice->dossier_id, $ids, true) ? [$apprentice->dossier_id => $apprentice->person_id] : []);
    expect(goStates())->toHaveCount(2);
    $this->getJson("{$this->url}/signer/{$apprentice->dossier_id}/{$apprentice->person_id}")->assertNotFound();

    $this->actingAs(l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Own]))->get($this->url)->assertNotFound();
});

it('reads the group in a number of queries independent of its size', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(GroupOpening::class)->rows($this->by, $this->session);

        return count(DB::getQueryLog());
    };
    app(GroupOpening::class)->send($this->by, $this->session);
    $count();
    $small = $count();
    foreach (['Denis', 'Evrard', 'Faure', 'Garnier'] as $name) {
        l2Enrol(l2Dossier(null, $this->training), $this->session, Person::query()->create(['first_name' => 'Ali', 'last_name' => $name, 'email' => mb_strtolower($name).'@example.test']));
    }
    app(GroupOpening::class)->send($this->by, $this->session);
    expect(Enrolment::query()->where('training_session_id', $this->session->id)->count())->toBe(7)->and($count())->toBe($small);
});

/** The trainee signs on the tablet. */
function goSign(Enrolment $e): void
{
    $url = test()->url."/signer/{$e->dossier_id}/{$e->person_id}";
    $read = test()->getJson($url)->assertOk()->json();
    test()->postJson($url, ['approved' => array_column($read['documents'], 'id'), 'hash' => $read['hash'], 'drawing' => sigDrawing()])->assertCreated();
}

it('never visas for the group a trainee whose birth date is unknown, nor calls visaed an opening someone has yet to sign', function () {
    $template = app(BookletTemplates::class)->forTraining($this->training->id, BookletKind::Centre);
    app(BookletTemplates::class)->save($template, ['name' => 'FLE', 'team' => [], 'training_ids' => [$this->training->id], 'das_ids' => [], 'parts' => array_map(
        fn (array $p) => $p['type'] === 'commitment' ? [...$p, 'signers' => ['trainee', 'legal']] : $p, $template->parts)], $this->by);
    $first = $this->enrolments[0];
    Person::query()->whereKey($first->person_id)->update(['birth_date' => null]);
    goSign($first);
    $row = fn () => app(GroupOpening::class)->rows($this->by, $this->session)[0];
    expect($row()['state'])->toBe('check')->and($row()['warning'])->toContain('date de naissance');
    $this->post($this->url.'/visa')->assertSessionHas('error', 'Aucune ouverture prête à viser.');

    // Visaed from his own booklet all the same, then found to be a minor.
    opening()->visa($first->dossier_id, $first->person_id, $this->by);
    expect($row()['state'])->toBe('visaed');
    Person::query()->whereKey($first->person_id)->update(['birth_date' => '2012-01-01']);
    expect($row()['state'])->toBe('to_send')->and($row()['signers'])->toHaveCount(2);
});

it('visas the others when the PDF of one fails', function () {
    goSign($this->enrolments[0]);
    goSign($this->enrolments[1]);
    $calls = 0;
    Http::swap(new HttpFactory);
    Http::fake(['gotenberg:3000/*' => function () use (&$calls) {
        return $calls++ === 0 ? Http::response('', 500) : Http::response('%PDF-1.7 ouverture', 200, ['Content-Type' => 'application/pdf']);
    }]);
    $this->post($this->url.'/visa')->assertSessionHas('error', fn (string $m) => str_contains($m, '1 ouverture visée.') && str_contains($m, 'Non visée : '));
    expect(array_count_values(goStates()))->toMatchArray(['ready' => 1, 'visaed' => 1]);
});

it('leaves out who abandoned and who is in the trash', function () {
    Enrolment::query()->whereKey($this->enrolments[0]->id)->toBase()->update(['status' => 'abandoned', 'left_on' => '2026-10-20',
        'abandon_reason_id' => DB::table('reference_items')->where('list', 'abandon_reason')->value('id')]);
    Person::query()->findOrFail($this->enrolments[1]->person_id)->delete();
    expect(goStates())->toHaveCount(1);
});
