<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Users\User;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\Opening\OpeningAlerts;
use App\Modules\Sessions\Booklets\Opening\OpeningParties;
use App\Modules\Sessions\Booklets\Opening\OpeningReminders;
use App\Modules\Sessions\Booklets\Opening\SendOpeningCopy;
use App\Modules\Sessions\Booklets\Opening\SendOpeningLink;
use App\Modules\Sessions\Booklets\SigningCode;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Gdpr\BookletAnonymisation;
use App\Modules\Sessions\Gdpr\FicheReferences;
use App\Modules\Sessions\Gdpr\OpeningAnonymisation;
use App\Modules\Sessions\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';
require_once __DIR__.'/Support/opening.php';

beforeEach(function () {
    adSetUp();
    Storage::fake('local');
    Company::factory()->default()->create(['name' => 'CAP FORMATION']);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $this->html = [];
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) {
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $this->html[] = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 ouverture', 200, ['Content-Type' => 'application/pdf']);
    }]);
    Mail::fake();
    $this->c = bookletApprentice();
    Person::query()->whereKey($this->c->person_id)->update(['email' => 'lea.durand@example.test', 'birth_date' => '2000-01-01']);
    $this->ids = [(string) $this->c->dossier_id, $this->c->person_id];
    $this->template = opTemplate($this->c);
    Queue::fake();
    $this->html = [];
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('asks nothing while the template has nothing to sign', function () {
    $this->template->delete();

    expect(opening()->state(...[...$this->ids, admin()]))->toBeNull();
});

it('asks the signers of the template: an adult has no legal representative, a minor has one', function () {
    expect(array_keys(opSigners($this->c)))->toBe(['trainee', 'tutor', 'employer'])
        ->and(opSigners($this->c)['employer']['missing'])->toContain('contrat');

    opMinor($this->c);
    opEmployer($this->c);

    expect(array_keys(opSigners($this->c)))->toBe(['trainee', 'legal', 'tutor', 'employer'])
        ->and(opSigners($this->c)['legal'])->toMatchArray(['name' => 'Marc DURAND', 'email' => 'marc.durand@example.test', 'status' => 'to_send', 'missing' => null])
        ->and(opSigners($this->c)['employer']['missing'])->toBeNull();
});

it('sends every link together, freezes the texts, and tells who has no address', function () {
    opMinor($this->c, null);
    opEmployer($this->c);

    $sent = opening()->send(...[...$this->ids, null, admin()]);

    expect($sent['sent'])->toBe(['lea.durand@example.test', 'paul.martin@example.test', 'ines.patron@example.test'])
        ->and($sent['missing'])->toBe(['Représentant légal'])
        ->and(Commitment::query()->count())->toBe(3)
        ->and(opSigners($this->c)['trainee']['status'])->toBe('pending');
    Queue::assertPushed(SendOpeningLink::class, 3);

    // The template changes: the booklet keeps its texts until it is refreshed.
    $parts = $this->template->parts;
    $parts[0]['title'] = 'Nouveau règlement';
    app(BookletTemplates::class)->save($this->template, [...$this->template->only(['name', 'cover_title', 'director_note', 'team']), 'training_ids' => [$this->c->training_id], 'parts' => $parts], admin());
    $titles = fn () => array_column(opSigners($this->c)['trainee']['documents'], 'title');
    expect($titles())->toContain('Règlement intérieur')->and(opState($this->c)['can_refresh'])->toBeTrue();
    opening()->refresh(...[...$this->ids, admin()]);
    expect($titles())->toContain('Nouveau règlement')->and(opState($this->c)['can_refresh'])->toBeFalse();
});

it('gives one link to a tutor who signs for the company too', function () {
    $tutor = AlternanceContract::query()->value('tutor_person_id');
    opEmployer($this->c, $tutor);

    opening()->send(...[...$this->ids, null, admin()]);

    $row = Commitment::query()->where('person_id', $tutor)->sole();
    expect($row->covers)->toBe(['tutor', 'employer'])
        ->and(array_column(opSigners($this->c)['tutor']['documents'], 'title'))->toBe(['Règlement intérieur', "Engagement de l'entreprise"])
        ->and(array_keys(opSigners($this->c)))->toBe(['trainee', 'tutor']);
});

it('keeps two links for a parent and an apprentice with the same address', function () {
    opMinor($this->c, 'lea.durand@example.test');

    opening()->send(...[...$this->ids, null, admin()]);

    expect(Commitment::query()->where('email', 'lea.durand@example.test')->count())->toBe(2)
        ->and(Commitment::query()->whereNull('person_id')->sole()->covers)->toBe(['legal']);
});

it('closes the former link when it is sent again', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    $first = opToken('lea.durand@example.test');
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    $second = opToken('lea.durand@example.test');

    expect($second)->not->toBe($first)->and(Commitment::query()->count())->toBe(1);
    $this->get("/livret-ouverture/{$first}")->assertNotFound();
    $this->get("/livret-ouverture/{$second}")->assertOk();
});

it('shows each signer his own information only', function () {
    opMinor($this->c);
    opEmployer($this->c);
    opening()->send(...[...$this->ids, null, admin()]);

    $tutor = opPage(opToken('paul.martin@example.test'));
    $json = json_encode($tutor, JSON_UNESCAPED_UNICODE);
    expect($json)->toContain('Paul')->toContain('Hôtel du Parc')->not->toContain('3 rue des Lilas')->not->toContain('marc.durand')
        ->not->toContain('lea.durand')->not->toContain('06 99 88 77 66')->not->toContain($this->c->number)
        ->and(array_column($tutor['documents'], 'title'))->toBe(['Règlement intérieur']);
    expect(json_encode(opPage(opToken('lea.durand@example.test')), JSON_UNESCAPED_UNICODE))->toContain('3 rue des Lilas')->not->toContain('06 99 88 77 66');
    expect(json_encode(opPage(opToken('marc.durand@example.test')), JSON_UNESCAPED_UNICODE))->toContain('06 99 88 77 66')->not->toContain('3 rue des Lilas');
});

it('refuses to sign without every document ticked, with a changed text, or with a wrong code', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    $token = opToken('lea.durand@example.test');
    $page = opPage($token);

    opSign($token, ['approved' => [$page['documents'][0]['id']]])->assertStatus(422)->assertJsonValidationErrors('approved');
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(2));
    opSign($token, ['hash' => str_repeat('0', 64)])->assertStatus(409);
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(2));
    opSign($token, ['code' => 'abcdef'])->assertStatus(422)->assertJsonValidationErrors(['code' => SigningCode::WRONG]);
    expect(Commitment::query()->sole()->code_tries)->toBe(1)->and(Commitment::query()->sole()->signed_at)->toBeNull();
});

it('signs once for every document and keeps the exact text signed', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    $token = opToken('lea.durand@example.test');

    opSign($token)->assertCreated();

    $row = Commitment::query()->sole();
    expect($row->mode)->toBe('online')->and($row->signer_name)->toBe('Léa DURAND')
        ->and(array_column($row->documents, 'title'))->toBe(['Règlement intérieur', "Engagement de l'apprenti", 'Charte informatique'])
        ->and($row->documents[1]['blocks'][0]['lines'][0])->toContain('Léa DURAND')
        ->and($row->documents[2]['sha256'])->toBe(hash('sha256', "%PDF-1.4\ncharte\n%%EOF"))
        ->and($row->documents_hash)->toBe(OpeningParties::hash($row->documents))
        ->and(Storage::disk('local')->exists((string) $row->signature_path))->toBeTrue();
    $this->get("/livret-ouverture/{$token}")->assertNotFound();
    expect(json_encode(AuditLog::query()->pluck('new_values')))->not->toContain('lea.durand@example.test');
    // Once signed, the texts no longer change.
    expect(fn () => opening()->refresh(...[...$this->ids, admin()]))->toThrow(UserFacingHttpException::class);
});

it('reads an annex by the link, never one of another signer', function () {
    opEmployer($this->c);
    opening()->send(...[...$this->ids, null, admin()]);
    $token = opToken('lea.durand@example.test');
    $annex = collect(opPage($token)['documents'])->firstWhere('type', 'pdf');

    expect($this->get("/livret-ouverture/{$token}/document/{$annex['id']}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())->toContain('charte');
    $this->get('/livret-ouverture/'.opToken('paul.martin@example.test')."/document/{$annex['id']}")->assertNotFound();
});

it('sends the centre the error a signer reports', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);

    $this->postJson('/livret-ouverture/'.opToken('lea.durand@example.test').'/erreur', ['note' => 'Mon adresse a changé.'])->assertOk();

    $note = opState($this->c)['notes'][0];
    expect($note)->toMatchArray(['text' => 'Mon adresse a changé.']);
    opening()->noteDone(...[...$this->ids, $note['id']]);
    expect(opState($this->c)['notes'])->toBe([]);
});

it('asks the new tutor to sign and keeps the signature of the former one', function () {
    opening()->send(...[...$this->ids, 'tutor', admin()]);
    opSign(opToken('paul.martin@example.test'))->assertCreated();
    $new = adPerson('Petit', ['first_name' => 'Jo', 'birth_date' => null, 'email' => 'jo.petit@example.test']);
    AlternanceContract::query()->sole()->update(['tutor_person_id' => $new->id]);

    expect(opSigners($this->c)['tutor'])->toMatchArray(['name' => 'Jo PETIT', 'status' => 'to_send'])
        ->and(array_column(opState($this->c)['former'], 'name'))->toBe(['Paul MARTIN']);
    opening()->send(...[...$this->ids, 'tutor', admin()]);
    expect(Commitment::query()->count())->toBe(2);
});

it('kills the link of a tutor replaced before signing', function () {
    opening()->send(...[...$this->ids, 'tutor', admin()]);
    $token = opToken('paul.martin@example.test');
    AlternanceContract::query()->sole()->update(['tutor_person_id' => adPerson('Petit', ['birth_date' => null])->id]);

    $this->get("/livret-ouverture/{$token}")->assertNotFound();
});

it('signs on the centre\'s screen or on paper, then the centre\'s visa archives the PDF and sends the copies', function () {
    opEmployer($this->c);
    $by = admin();
    $pending = opSigners($this->c);
    expect(fn () => opening()->visa(...[...$this->ids, $by]))->toThrow(UserFacingHttpException::class);

    $tick = fn (string $key) => ['approved' => array_column($pending[$key]['documents'], 'id'), 'hash' => $pending[$key]['hash'], 'drawing' => sigDrawing()];
    // The company's signer says what he is.
    expect(fn () => opening()->signOnSite(...[...$this->ids, 'employer', $tick('employer'), $by]))->toThrow(ValidationException::class);
    opening()->signOnSite(...[...$this->ids, 'employer', [...$tick('employer'), 'title' => 'Gérante'], $by]);
    opening()->signOnSite(...[...$this->ids, 'trainee', $tick('trainee'), $by]);
    expect(opState($this->c)['can_visa'])->toBeFalse();
    opening()->paper(...[...$this->ids, 'tutor', $by]);
    expect(opState($this->c)['can_visa'])->toBeTrue();

    opening()->visa(...[...$this->ids, $by]);

    $booklet = FollowUpBooklet::query()->sole();
    $archive = $booklet->archives[0];
    expect(opState($this->c)['visa'])->not->toBeNull()->and(opState($this->c)['can_visa'])->toBeFalse()
        ->and(hash('sha256', Storage::disk('local')->get($archive['path'])))->toBe($archive['sha256']);
    $html = implode('', $this->html);
    expect($html)->toContain('Règlement intérieur')->toContain('Gérante')->toContain('Signé sur papier')->toContain('Signé sur place')
        ->not->toContain('3 rue des Lilas')->not->toContain('06 99 88 77 66');
    Queue::assertPushed(SendOpeningCopy::class, 3);
    expect(fn () => opening()->visa(...[...$this->ids, $by]))->toThrow(UserFacingHttpException::class);

    (new SendOpeningCopy($booklet->id, $archive['id'], Commitment::query()->whereNotNull('email')->firstOrFail()->id))->handle();
    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => $m->pdf !== null && str_starts_with($m->pdf['content'], '%PDF'));

    // Served from its archive, refused once altered; the texts signed stay readable when the template goes.
    $url = opState($this->c)['archives'][0]['url'];
    $this->actingAs(admin(twoFactor: true))->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    Storage::disk('local')->put($archive['path'], '%PDF altered');
    $this->get($url)->assertStatus(409);
});

it('prints the signed text and its signatures in the booklet', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    opSign(opToken('lea.durand@example.test'))->assertCreated();
    $this->template->delete();

    $this->actingAs(admin(twoFactor: true))->get(route('sessions.booklets.company.pdf', $this->ids))->assertOk();

    expect(implode('', $this->html))->toContain('Engagement de l&#039;apprenti')->toContain('Signé en ligne');
});

it('drives the opening from the booklet page, in the reach of the user only', function () {
    $user = userWithPermissions([Permissions::BOOKLETS_MANAGE]);
    $this->actingAs($user)->get(route('sessions.booklets.show', [...$this->ids, 'partie' => 'ouverture']))->assertOk()
        ->assertInertia(fn ($p) => $p->where('tab', 'ouverture')->has('opening.signers', 3)->has('opening.checklist'));
    $this->post(route('sessions.booklets.opening.send', $this->ids), ['signer' => 'trainee'])->assertRedirect()->assertSessionHas('success');
    expect(Commitment::query()->count())->toBe(1);
    $this->post(route('sessions.booklets.opening.paper', [...$this->ids, 'trainee']))->assertRedirect();
    expect(Commitment::query()->sole()->mode)->toBe('paper');

    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW]))->post(route('sessions.booklets.opening.send', $this->ids))->assertForbidden();
});

it('reminds a signer after 7 and 14 days with a new link, once, while his link is still his', function () {
    AutomationSettings::save(['booklet' => true]);
    opening()->send(...[...$this->ids, null, admin()]);
    opSign(opToken('lea.durand@example.test'))->assertCreated();
    $before = opToken('paul.martin@example.test');
    $run = function (string $day): int {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($day.' 08:00', 'Europe/Paris'));

        return app(OpeningReminders::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay());
    };

    expect($run('2027-01-16'))->toBe(0)->and($run('2027-01-17'))->toBe(1)->and($run('2027-01-18'))->toBe(0)
        ->and(opToken('paul.martin@example.test'))->not->toBe($before)
        ->and($run('2027-01-24'))->toBe(1)->and($run('2027-02-10'))->toBe(0);
});

it('lists the unfinished openings 30 days after the start of the contract, and the errors reported', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    $user = admin();
    expect(opAlerts($user))->toBe([0, 0]);

    Commitment::query()->sole()->forceFill(['note' => 'Adresse fausse', 'note_at' => now()])->save();
    CarbonImmutable::setTestNow('2027-02-04 10:00');

    expect(opAlerts($user))->toBe([1, 1]);
    $outsider = userWithPermissions([Permissions::SESSIONS_VIEW]);
    expect(opAlerts($outsider))->toBe([0, 0]);
});

it('anonymises the signers, keeps the proof, and exports what it holds of a person', function () {
    opening()->send(...[...$this->ids, 'tutor', admin()]);
    opSign(opToken('paul.martin@example.test'))->assertCreated();
    $row = Commitment::query()->sole();
    [$path, $hash, $tutor] = [(string) $row->signature_path, $row->documents_hash, (string) $row->person_id];
    expect(OpeningAnonymisation::export($tutor)[0])->toMatchArray(['signataire' => "Maître d'apprentissage", 'nom' => 'Paul MARTIN', 'email' => 'paul.martin@example.test'])
        ->and(OpeningAnonymisation::export($this->c->person_id)[0])->not->toHaveKey('email');

    BookletAnonymisation::scrub([$tutor]);

    $row = $row->fresh();
    expect($row->only(['signer_name', 'email', 'documents', 'signature_path', 'ip', 'agent']))->each->toBeNull()
        ->and($row->signed_at)->not->toBeNull()->and($row->documents_hash)->toBe($hash)
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
});

it('keeps the booklet and its signatures when two people are merged', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    opSign(opToken('lea.durand@example.test'))->assertCreated();
    $kept = adPerson('Durand', ['first_name' => 'Léa']);

    FicheReferences::merge('person', $kept->id, $this->c->person_id);

    expect(FollowUpBooklet::query()->sole()->person_id)->toBe($kept->id)->and(Commitment::query()->sole()->person_id)->toBe($kept->id)
        ->and(FicheReferences::linked('person', $kept->id))->toBeTrue();
});

it('keeps an annex a booklet still reads when the template drops it', function () {
    opening()->send(...[...$this->ids, 'trainee', admin()]);
    $parts = array_values(array_filter($this->template->parts, fn (array $p) => $p['type'] !== 'pdf'));
    app(BookletTemplates::class)->save($this->template, [...$this->template->only(['name', 'cover_title', 'director_note', 'team']), 'training_ids' => [$this->c->training_id], 'parts' => $parts], admin());

    $token = opToken('lea.durand@example.test');
    $annex = collect(opPage($token)['documents'])->firstWhere('type', 'pdf');
    $this->get($annex['url'])->assertOk();
    // The same annex on the centre's screen.
    $this->actingAs(admin(twoFactor: true))->get(collect(opSigners($this->c)['trainee']['documents'])->firstWhere('type', 'pdf')['url'])->assertOk();
});

/** @return array{0: int, 1: int} late openings, openings with an error reported */
function opAlerts(User $user): array
{
    $alerts = OpeningAlerts::of($user);

    return [count($alerts['late']), count($alerts['notes'])];
}

it('kills the link of a legal representative replaced before signing, and keeps a signature already given', function () {
    opMinor($this->c);
    opening()->send(...[...$this->ids, 'legal', admin()]);
    $father = opToken('marc.durand@example.test');
    $mother = ['last_name' => 'Petit', 'first_name' => 'Anne', 'relationship' => 'Mère', 'phone' => '06 11 11 11 11', 'email' => 'anne.petit@example.test'];
    $this->c->forceFill(['legal_representative' => $mother])->save();

    $this->get("/livret-ouverture/{$father}")->assertNotFound();
    expect(opSigners($this->c)['legal'])->toMatchArray(['name' => 'Anne PETIT', 'status' => 'to_send']);

    opening()->send(...[...$this->ids, 'legal', admin()]);
    opSign(opToken('anne.petit@example.test'))->assertCreated();
    expect(Commitment::query()->whereNotNull('signed_at')->sole()->only(['signer_name', 'email']))->toBe(['signer_name' => 'Anne PETIT', 'email' => 'anne.petit@example.test']);

    // Changed after signing: one representative has signed, the other is not asked.
    $this->c->forceFill(['legal_representative' => [...$mother, 'first_name' => 'Marc']])->save();
    expect(opSigners($this->c)['legal'])->toMatchArray(['name' => 'Anne PETIT', 'status' => 'signed']);
});

it('shows on the page what the centre must know after a sending and a visa', function () {
    $this->actingAs(admin(twoFactor: true));
    $page = route('sessions.booklets.show', [...$this->ids, 'partie' => 'ouverture'], false);
    $flash = fn () => $this->get($page)->assertOk()->viewData('page')['props']['flash']['status'];

    $this->from($page)->post(route('sessions.booklets.opening.send', $this->ids))->assertRedirect($page);
    expect($flash())->toContain('lea.durand@example.test')->toContain('Pas encore envoyé, faute d\'adresse : entreprise');
    $this->from($page)->post(route('sessions.booklets.opening.paper', [...$this->ids, 'trainee']))->assertRedirect($page);
    expect($flash())->toBe('Signature sur papier enregistrée.');
});

it('keeps the error of a signer replaced on the page until it is dealt with', function () {
    $user = admin(twoFactor: true);
    opening()->send(...[...$this->ids, 'tutor', $user]);
    $this->postJson('/livret-ouverture/'.opToken('paul.martin@example.test').'/erreur', ['note' => 'Je ne suis plus son tuteur'])->assertSuccessful();
    AlternanceContract::query()->sole()->update(['tutor_person_id' => adPerson('Petit', ['birth_date' => null])->id]);

    $note = opState($this->c)['notes'][0];
    expect($note)->toMatchArray(['name' => 'Paul MARTIN', 'text' => 'Je ne suis plus son tuteur'])->and(opAlerts($user))->toBe([0, 1]);

    $other = Commitment::query()->create(['booklet_id' => FollowUpBooklet::query()->sole()->id, 'covers' => ['trainee'], 'note' => 'Autre', 'note_at' => now()]);
    $this->actingAs($user)->delete(route('sessions.booklets.opening.note', [...$this->ids, $note['id']]))->assertRedirect();
    expect(array_column(opState($this->c)['notes'], 'id'))->toBe([$other->id]);
    $this->delete(route('sessions.booklets.opening.note', [...$this->ids, (string) Str::uuid7()]))->assertNotFound();
});

it('lists the openings to deal with from « À traiter »', function () {
    $user = admin(twoFactor: true);
    opening()->send(...[...$this->ids, 'trainee', $user]);
    $rows = fn (string $query) => $this->actingAs($user)->get('/livrets'.$query)->assertOk()->viewData('page')['props']['rows'];
    expect($rows('')[0]['opening'])->toBe(['status' => 'pending', 'late' => false, 'note' => false])->and($rows('?ouverture=erreur'))->toBe([]);

    Commitment::query()->sole()->forceFill(['note' => 'Adresse fausse', 'note_at' => now()])->save();
    CarbonImmutable::setTestNow('2027-02-04 10:00');
    $this->flushSession();
    expect($rows('?ouverture=erreur')[0]['opening'])->toBe(['status' => 'pending', 'late' => true, 'note' => true])->and($rows('?ouverture=retard'))->toHaveCount(1);
});

it('keeps the opening within reach once the enrolment is cancelled', function () {
    $user = admin(twoFactor: true);
    opening()->send(...[...$this->ids, 'trainee', $user]);
    Enrolment::query()->where('dossier_id', $this->c->dossier_id)->update(['status' => 'cancelled']);

    $props = $this->actingAs($user)->get(route('sessions.booklets.show', [...$this->ids, 'partie' => 'ouverture']))->assertOk()->viewData('page')['props'];
    expect($props['tab'])->toBe('ouverture')->and($props['opening']['signers'])->not->toBeEmpty();
});

it('still saves a template one of whose trainings was deleted', function () {
    $this->actingAs(admin(twoFactor: true));
    Training::query()->whereKey($this->c->training_id)->sole()->delete();
    $form = $this->get("/livrets/modeles/{$this->template->id}")->assertOk()->viewData('page')['props']['template'];
    expect($form['training_ids'])->toBe([]);

    $this->put("/livrets/modeles/{$this->template->id}", $form)->assertSessionHasNoErrors()->assertRedirect();
});
