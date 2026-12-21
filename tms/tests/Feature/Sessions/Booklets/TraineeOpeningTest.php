<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CentrePdf;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\Opening\BookletOpening;
use App\Modules\Sessions\Booklets\Opening\Commitment;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\Opening\OpeningAlerts;
use App\Modules\Sessions\Booklets\Opening\OpeningReminders;
use App\Modules\Sessions\Booklets\Opening\SendOpeningCopy;
use App\Modules\Sessions\Booklets\Opening\SendOpeningLink;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use App\Modules\Sessions\Booklets\Templates\BookletTemplates;
use App\Modules\Sessions\Booklets\Templates\TemplateParts;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\EnrolmentAdjustment;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/signing.php';
require_once __DIR__.'/../Support/journal.php';
require_once __DIR__.'/../../Admissions/Support/opening.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    Company::factory()->default()->create(['name' => 'CAP FORMATION']);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $this->html = [];
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) {
        $this->html[] = collect($request->data())->firstWhere('filename', 'index.html')['contents'] ?? '';

        return Http::response('%PDF-1.7 ouverture', 200, ['Content-Type' => 'application/pdf']);
    }]);
    Mail::fake();
    Queue::fake();
    ['session' => $this->session, 'training' => $this->training, 'enrolments' => [$this->lea]] = sjGroup();
    Person::query()->whereKey($this->lea->person_id)->update(['email' => 'lea.durand@example.test', 'birth_date' => '2000-01-01']);
    $this->ids = [$this->lea->dossier_id, $this->lea->person_id];
    $this->by = admin(twoFactor: true);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** The centre template of the training: one commitment of the trainee and of his legal representative. */
function trTemplate(string $trainingId): void
{
    app(BookletTemplates::class)->save(null, ['kind' => 'centre', 'name' => 'FLE', 'team' => [], 'training_ids' => [$trainingId], 'das_ids' => [], 'parts' => [
        ...TemplateParts::defaults(BookletKind::Centre),
        ['type' => 'commitment', 'title' => 'Engagement du stagiaire', 'enabled' => true, 'body' => '{stagiaire} suit « {formation} » du {debut} au {fin}.', 'signers' => ['trainee', 'legal']],
    ]], admin());
}

/** The dossier gets an alternance contract whose apprentice is this person. */
function trContract(string $dossierId, string $personId): void
{
    Paperwork::registerAlternance(fn (string $id) => $id !== $dossierId ? null : ['apprentice_person_id' => $personId, 'training_id' => null,
        'starts_on' => '2026-10-01', 'ends_on' => '2027-09-30']);
}

function trTick(array $signer): array
{
    return ['approved' => array_column($signer['documents'], 'id'), 'hash' => $signer['hash'], 'drawing' => sigDrawing()];
}

it('has no opening while the template asks nothing, then one with the trainee alone', function () {
    expect(opening()->state(...[...$this->ids, $this->by]))->toBeNull();
    trTemplate($this->training->id);

    $state = opening()->state(...[...$this->ids, $this->by]);
    expect(array_column($state['signers'], 'label'))->toBe(['Stagiaire'])
        ->and($state['signers'][0])->toMatchArray(['name' => 'Léa DURAND', 'missing' => null, 'status' => 'to_send', 'needs_title' => false])
        ->and($state['signers'][0]['documents'][0]['blocks'][0]['lines'][0])->toContain('Léa DURAND suit')->toContain('du 01/10/2026 au 30/11/2026')
        ->and($state['editable'])->toBeTrue()->and($state['notice'])->toBeNull();

    $this->actingAs($this->by)->get(route('sessions.booklets.show', [...$this->ids, 'partie' => 'ouverture']))->assertOk()
        ->assertInertia(fn ($p) => $p->where('tab', 'ouverture')->where('opening.signers.0.label', 'Stagiaire'));
});

it('asks the legal representative of a minor, and says where to type him', function () {
    trTemplate($this->training->id);
    Person::query()->whereKey($this->lea->person_id)->update(['birth_date' => '2010-01-01']);
    $signer = fn () => collect(opening()->state(...[...$this->ids, $this->by])['signers'])->keyBy('key')['legal'];
    expect($signer())->toMatchArray(['label' => 'Représentant légal', 'name' => null])->and($signer()['missing'])->toContain('candidature');

    Paperwork::registerLegalRepresentatives(fn (array $ids) => [$this->ids[0] => [$this->ids[1] => ['legal_first_name' => 'Marc', 'legal_last_name' => 'Durand',
        'legal_email' => 'marc@example.test', 'url' => '/admissions/x', 'url_permission' => 'admissions.candidatures.view']]]);
    expect($signer())->toMatchArray(['name' => 'Marc DURAND', 'email' => 'marc@example.test', 'missing' => null]);
});

it('sends the link, shows the trainee his session, and takes his signature with the code', function () {
    trTemplate($this->training->id);
    opening()->send(...[...$this->ids, null, $this->by]);
    expect(FollowUpBooklet::query()->sole()->kind)->toBe(BookletKind::Centre);

    Queue::pushed(SendOpeningLink::class)->each(fn (SendOpeningLink $job) => $job->handle());
    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => str_contains($m->text, 'livret de suivi') && str_contains($m->text, 'stagiaire') && ! str_contains($m->text, 'apprenti'));

    $token = opToken('lea.durand@example.test');
    $page = opPage($token);
    expect($page['title'])->toBe('Livret de suivi : ouverture')->and($page['role'])->toBe('Stagiaire')
        ->and(array_column($page['information'], 'title'))->toBe(['Vous', 'La formation'])
        ->and(json_encode($page, JSON_UNESCAPED_UNICODE))->not->toContain('pprenti');
    opSign($token)->assertCreated();
    expect(Commitment::query()->sole()->mode)->toBe('online');
    $this->get("/livret-ouverture/{$token}")->assertNotFound();
});

it('archives the signed opening of a trainee with the visa, and sends his copy', function () {
    trTemplate($this->training->id);
    $signer = opening()->state(...[...$this->ids, $this->by])['signers'][0];
    opening()->signOnSite(...[...$this->ids, 'trainee', trTick($signer), $this->by]);
    opening()->visa(...[...$this->ids, $this->by]);

    $html = implode('', $this->html);
    expect($html)->toContain('Livret de suivi : ouverture')->toContain('Stagiaire')->toContain('du 01/10/2026 au 30/11/2026')->not->toContain('pprenti');
    Queue::assertPushed(SendOpeningCopy::class, 1);
    Queue::pushed(SendOpeningCopy::class)->each(fn (SendOpeningCopy $job) => $job->handle());
    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => $m->pdf !== null && $m->pdf['name'] === 'Livret-de-suivi-ouverture.pdf');
});

it('sends nothing any more once the enrolment is cancelled, and stays readable', function () {
    trTemplate($this->training->id);
    opening()->send(...[...$this->ids, null, $this->by]);
    $token = opToken('lea.durand@example.test');
    Enrolment::query()->whereKey($this->lea->id)->update(['status' => 'cancelled']);

    expect(fn () => opening()->send(...[...$this->ids, null, $this->by]))->toThrow(UserFacingHttpException::class, BookletOpening::NO_BOOKLET)
        ->and(opening()->state(...[...$this->ids, $this->by])['editable'])->toBeFalse();
    $this->get("/livret-ouverture/{$token}")->assertNotFound();
});

it('takes the alternance template when a contract arrives before any signature', function () {
    trTemplate($this->training->id);
    opening()->send(...[...$this->ids, null, $this->by]);
    $token = opToken('lea.durand@example.test');
    trContract(...$this->ids);
    $this->get("/livret-ouverture/{$token}")->assertNotFound();

    $alternance = app(BookletTemplates::class)->default();
    app(BookletTemplates::class)->save($alternance, ['name' => $alternance->name, 'team' => [], 'training_ids' => [], 'das_ids' => [], 'parts' => [
        ...$alternance->parts, ['type' => 'commitment', 'title' => 'Engagement de l\'apprenti', 'enabled' => true, 'body' => '{apprenti} s\'engage.', 'signers' => ['trainee']]]], $this->by);
    $state = opening()->state(...[...$this->ids, $this->by]);
    expect($state['signers'][0])->toMatchArray(['label' => 'Apprenti', 'status' => 'to_send'])->and($state['opened_on'])->toBeNull();

    opening()->send(...[...$this->ids, null, $this->by]);
    $booklet = FollowUpBooklet::query()->sole();
    expect($booklet->kind)->toBe(BookletKind::Alternance)->and(array_column($booklet->content['parts'], 'title'))->toContain('Engagement de l\'apprenti');
});

it('keeps the opening as signed when a contract arrives afterwards, and says so', function () {
    trTemplate($this->training->id);
    $signer = opening()->state(...[...$this->ids, $this->by])['signers'][0];
    opening()->signOnSite(...[...$this->ids, 'trainee', trTick($signer), $this->by]);
    trContract(...$this->ids);

    $state = opening()->state(...[...$this->ids, $this->by]);
    expect($state['signers'][0])->toMatchArray(['label' => 'Stagiaire', 'status' => 'signed'])->and($state['notice'])->toContain('avant le contrat')
        ->and(FollowUpBooklet::query()->sole()->kind)->toBe(BookletKind::Centre);
    opening()->visa(...[...$this->ids, $this->by]);
    expect(FollowUpBooklet::query()->sole()->visa_at)->not->toBeNull();
});

it('reminds a trainee, and is late only 30 days after the first sending', function () {
    trTemplate($this->training->id);
    expect(OpeningAlerts::of($this->by)['late'])->toBe([]);
    opening()->send(...[...$this->ids, null, $this->by]);
    CarbonImmutable::setTestNow('2026-10-23 10:00');
    expect(app(OpeningReminders::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay()))->toBe(1);
    CarbonImmutable::setTestNow('2026-11-13 10:00');
    expect(OpeningAlerts::of($this->by)['late'])->toBe([]);
    CarbonImmutable::setTestNow('2026-11-15 10:00');
    expect(OpeningAlerts::of($this->by)['late'])->toHaveCount(1);
});

it('answers 404 out of the reach of the user', function () {
    trTemplate($this->training->id);
    $this->actingAs(l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Own]))
        ->post(route('sessions.booklets.opening.send', $this->ids))->assertNotFound();
});

it('leaves nothing pending when a contract arrives and the alternance template asks no signature', function () {
    trTemplate($this->training->id);
    opening()->send(...[...$this->ids, null, $this->by]);
    Commitment::query()->update(['note' => 'Erreur de date', 'note_at' => now()]);
    trContract(...$this->ids);
    CarbonImmutable::setTestNow('2026-12-15 10:00');

    expect(OpeningAlerts::of($this->by))->toBe(['late' => [], 'notes' => []]);
    $this->actingAs($this->by)->get(route('sessions.booklets.show', $this->ids))->assertOk()
        ->assertInertia(fn ($p) => $p->where('tabs', fn ($tabs) => ! collect($tabs)->contains('ouverture')));
});

it('counts the reminders from the new sending once the opening became that of an apprentice', function () {
    trTemplate($this->training->id);
    opening()->send(...[...$this->ids, null, $this->by]);
    $former = Commitment::query()->sole()->id;
    trContract(...$this->ids);
    $alternance = app(BookletTemplates::class)->default();
    app(BookletTemplates::class)->save($alternance, ['name' => $alternance->name, 'team' => [], 'training_ids' => [], 'das_ids' => [], 'parts' => [
        ...$alternance->parts, ['type' => 'commitment', 'title' => 'Engagement', 'enabled' => true, 'body' => 'Je m\'engage.', 'signers' => ['trainee']]]], $this->by);
    CarbonImmutable::setTestNow('2026-11-10 10:00');
    opening()->send(...[...$this->ids, null, $this->by]);
    $row = Commitment::query()->sole();
    expect($row->id)->not->toBe($former)->and($row->first_sent_at->toDateString())->toBe('2026-11-10')
        ->and(app(OpeningReminders::class)->run(CarbonImmutable::now('Europe/Paris')->startOfDay()))->toBe(0);
});

it('prints the trainers of the séances in the team of a template nobody typed a team in, but not in the default one', function () {
    trTemplate($this->training->id);
    $pdf = app(CentrePdf::class);
    $data = [...$pdf->data(...$this->ids), 'teachers' => [['name' => 'Paul MARTIN', 'modules' => ['Grammaire']]]];
    $templates = app(BookletTemplates::class);
    $pdf->assemble($data, BookletTemplates::content($templates->forTraining($this->training->id, BookletKind::Centre)));
    expect(implode('', $this->html))->toContain('Paul MARTIN');
    $this->html = [];
    $pdf->assemble($data, BookletTemplates::content($templates->default(BookletKind::Centre)));
    expect(implode('', $this->html))->not->toContain('Paul MARTIN');
});

it('prints the partners and the pathway of a trainee in the centre booklet, with his exempted modules', function () {
    expect(BookletKind::Centre->filled())->toHaveKeys(['partners', 'pathway'])
        ->and(BookletKind::Centre->filledDescriptions())->toHaveKeys(['partners', 'pathway']);
    $hygiene = SessionModule::query()->create(['training_session_id' => $this->session->id, 'position' => 9, 'title' => 'Hygiène alimentaire', 'planned_minutes' => 420, 'dating_mode' => 'seances']);
    EnrolmentAdjustment::query()->create(['enrolment_id' => $this->lea->id, 'kind' => EnrolmentAdjustment::EXEMPT_MODULE, 'session_module_id' => $hygiene->id]);
    app(BookletTemplates::class)->save(null, ['kind' => 'centre', 'name' => 'Cuisine', 'team' => [], 'training_ids' => [$this->training->id], 'das_ids' => [], 'parts' => [
        ...TemplateParts::defaults(BookletKind::Centre),
    ]], admin());

    $pdf = app(CentrePdf::class);
    $pdf->assemble($pdf->data(...$this->ids), BookletTemplates::content(app(BookletTemplates::class)->forTraining($this->training->id, BookletKind::Centre)));
    $html = implode('', $this->html);

    expect($html)->toContain('Présentation des partenaires')->toContain('lea.durand@example.test')->toContain('01/01/2000')
        ->toContain('CAP FORMATION')
        ->toContain('Parcours de formation')->toContain('Hygiène alimentaire')->toContain('7 h')->toContain('Dispensé');
});
