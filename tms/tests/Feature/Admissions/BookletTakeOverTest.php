<?php

use App\Modules\Admissions\Booklet\BookletEvaluation;
use App\Modules\Admissions\Booklet\BookletLink;
use App\Modules\Admissions\Booklet\BookletMonth;
use App\Modules\Admissions\Booklet\BookletVisit;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\DossierCreation;
use App\Modules\Core\Automation\AutomationSend;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\FollowUpVisits;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Every old row of the booklet (taken_over_at aside), to prove nothing else is written nor deleted.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function tkSnapshot(): array
{
    $out = [];
    foreach (['booklet_months', 'booklet_links', 'booklet_evaluations', 'booklet_visits'] as $table) {
        $out[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($r) => array_diff_key((array) $r, ['taken_over_at' => true]))->all();
    }

    return $out;
}

/**
 * A booklet copied from a real one (names changed): January signed by both and visaed, the
 * centre part taken over at step 1; February signed by the apprentice, the tutor's link open
 * with a code asked; company marks, two visits (one deleted), the automation's claims.
 *
 * @return array{c: Candidature, links: array<string, string>, key: string, trainer: User}
 */
function tkBooklet(): array
{
    $c = bookletApprentice();
    $trainer = admin();
    $key = bookletSkillKey();
    $links = [
        'jan_apprentice' => tkLink($c, '2027-01-01', 'apprentice', ['closed_at' => '2027-02-02 18:00:00', 'created_at' => '2027-02-01 07:15:00']),
        'jan_tutor' => tkLink($c, '2027-01-01', 'tutor', ['person_id' => (string) Str::uuid(), 'closed_at' => '2027-02-04 12:00:00', 'created_at' => '2027-02-02 18:00:01']),
        'feb_apprentice' => tkLink($c, '2027-02-01', 'apprentice', ['closed_at' => '2027-02-12 08:00:00', 'created_at' => '2027-02-11 07:15:00']),
        'feb_tutor' => tkLink($c, '2027-02-01', 'tutor', ['person_id' => (string) Str::uuid(), 'created_at' => '2027-02-12 08:00:01',
            'code_hash' => str_repeat('c', 64), 'code_expires_at' => '2027-02-15 09:05:00', 'code_sent_at' => '2027-02-15 08:55:00', 'code_attempts' => 2]),
    ];
    tkRow('booklet_months', $c, ['month' => '2027-01-01', 'place' => 'company',
        'apprentice_entries' => ['w1' => 'Mise en place', 'w2' => 'Service du midi'], 'observations' => ['w1' => 'Très investie'],
        'apprentice_signed_at' => '2027-02-02 18:00:00', 'apprentice_signature_path' => 'tenants/x/booklet_signatures/jan-a.png',
        'apprentice_signer_name' => 'Léa DURAND', 'apprentice_ip' => '10.0.0.1', 'apprentice_agent' => 'Firefox', 'apprentice_link_id' => $links['jan_apprentice'],
        'tutor_signed_at' => '2027-02-04 12:00:00', 'tutor_signature_path' => 'tenants/x/booklet_signatures/jan-t.png', 'tutor_signer_name' => 'Paul MARTIN',
        'tutor_ip' => '10.0.0.2', 'tutor_agent' => 'Safari', 'tutor_link_id' => $links['jan_tutor'],
        'visa_by' => $trainer->id, 'visa_at' => '2027-02-05 09:00:00', 'updated_at' => '2027-02-05 09:00:00']);
    tkRow('booklet_months', $c, ['month' => '2027-02-01', 'place' => 'company', 'apprentice_entries' => ['w1' => 'Desserts'],
        'apprentice_signed_at' => '2027-02-12 08:00:00', 'apprentice_signature_path' => 'tenants/x/booklet_signatures/feb-a.png',
        'apprentice_signer_name' => 'Léa DURAND', 'apprentice_link_id' => $links['feb_apprentice'], 'updated_at' => '2027-02-12 08:00:00']);
    // The centre page of January, taken over at step 1 (stamped), sharing the apprentice's drawing.
    tkRow('booklet_months', $c, ['month' => '2027-01-01', 'place' => 'centre', 'apprentice_signed_at' => '2027-02-02 18:00:00',
        'apprentice_signature_path' => 'tenants/x/booklet_signatures/jan-a.png', 'apprentice_link_id' => $links['jan_apprentice'], 'taken_over_at' => '2027-02-06 03:00:00']);
    FollowUpBooklets::importCentre($c->dossier_id, $c->person_id, [['month' => '2027-01-01', 'trainee_signed_at' => '2027-02-02 18:00:00',
        'trainee_signature_path' => 'tenants/x/booklet_signatures/jan-a.png', 'trainee_link_id' => $links['jan_apprentice'], 'created_at' => '2027-01-31 09:00:00', 'updated_at' => '2027-02-02 18:00:00']], []);
    tkRow('booklet_evaluations', $c, ['skill_key' => $key, 'side' => 'company', 'level' => 'ECA', 'updated_at' => '2027-02-04 12:00:00']);
    tkRow('booklet_visits', $c, ['visited_on' => '2027-01-20', 'points' => 'Bonne intégration dans la brigade', 'trainer_user_id' => $trainer->id, 'created_by' => $trainer->id]);
    tkRow('booklet_visits', $c, ['visited_on' => '2027-01-21', 'points' => 'Saisie en double', 'deleted_at' => '2027-01-22 10:00:00']);
    tkClaim('booklet', $c->id, '2027-01:apprentice');
    tkClaim('booklet', $c->id, '2027-02:apprentice');
    tkClaim('booklet_reminder', $c->id, '2027-02:tutor:1');

    return ['c' => $c, 'links' => $links, 'key' => $key, 'trainer' => $trainer];
}

it('takes the company part, the links, the visits and the claims over, the old rows untouched', function () {
    ['c' => $c, 'links' => $links, 'key' => $key, 'trainer' => $trainer] = tkBooklet();
    $before = tkSnapshot();

    $this->artisan('tms:booklets:migrate')
        ->expectsOutputToContain('2 page(s) entreprise et 1 évaluation(s) entreprise reprises, 4 lien(s), 2 visite(s) et 3 envoi(s) automatique(s) repris')
        ->assertSuccessful();

    $pages = FollowUpPage::query()->where('part', 'company')->orderBy('month')->get();
    expect($pages)->toHaveCount(2);
    [$january, $february] = $pages->all();
    expect($january->only(['dossier_id', 'person_id']))->toBe(['dossier_id' => $c->dossier_id, 'person_id' => $c->person_id])
        ->and($january->entries)->toBe(['w1' => 'Mise en place', 'w2' => 'Service du midi'])
        ->and($january->observations)->toBe(['w1' => 'Très investie'])
        ->and($january->trainee_signature_path)->toBe('tenants/x/booklet_signatures/jan-a.png')
        ->and($january->trainee_link_id)->toBe($links['jan_apprentice'])
        ->and($january->tutor_signature_path)->toBe('tenants/x/booklet_signatures/jan-t.png')
        ->and($january->tutor_signer_name)->toBe('Paul MARTIN')
        ->and($january->tutor_link_id)->toBe($links['jan_tutor'])
        ->and($january->visa_by)->toBe($trainer->id)
        ->and($january->updated_at->format('Y-m-d H:i'))->toBe('2027-02-05 09:00')
        // The centre page of the month shares the apprentice's drawing, untouched.
        ->and(FollowUpPage::query()->where('part', 'centre')->sole()->trainee_signature_path)->toBe('tenants/x/booklet_signatures/jan-a.png');

    // The links: same id, same token hash, the code asked before still checkable.
    $tutor = FollowUpLink::query()->findOrFail($links['feb_tutor']);
    $old = BookletLink::query()->findOrFail($links['feb_tutor']);
    expect(FollowUpLink::query()->count())->toBe(4)
        ->and($tutor->follow_up_page_id)->toBe($february->id)
        ->and($tutor->signer)->toBe('tutor')
        ->and($tutor->token_hash)->toBe($old->token_hash)
        ->and($tutor->code_hash)->toBe(str_repeat('c', 64))
        ->and($tutor->code_tries)->toBe(2)
        ->and($tutor->isOpen())->toBeTrue()
        ->and(FollowUpLink::query()->findOrFail($links['jan_apprentice'])->signer)->toBe('trainee');

    $months = CompanyPages::months($c->dossier_id, $c->person_id);
    expect($months[0]['page']['trainee']['status'])->toBe('signed')
        ->and($months[0]['page']['tutor']['status'])->toBe('sent')
        ->and($months[0]['links']['tutor']['open'])->toBeTrue()
        ->and($months[1]['page']['tutor']['status'])->toBe('signed')
        ->and($months[1]['page']['visa']['at'])->toBe('05/02/2027')
        ->and(FollowUpEvaluation::query()->where('side', 'company')->sole()->only(['skill_key', 'level']))->toBe(['skill_key' => $key, 'level' => 'ECA'])
        ->and(FollowUpVisit::withTrashed()->count())->toBe(2)
        ->and(array_column(FollowUpVisits::list($c->dossier_id, $c->person_id), 'points'))->toBe(['Bonne intégration dans la brigade']);

    // The claims under the company page of their month, the older ones kept.
    $claims = AutomationSend::query()->whereIn('subject_id', [$january->id, $february->id])->get()
        ->map(fn ($s) => [$s->kind, $s->subject_id === $january->id ? '2027-01' : '2027-02', $s->occurrence])->all();
    expect($claims)->toEqualCanonicalizing([['booklet', '2027-01', 'trainee'], ['booklet', '2027-02', 'trainee'], ['booklet_reminder', '2027-02', 'tutor:1']])
        ->and(AutomationSend::query()->where('subject_id', $c->id)->count())->toBe(3);

    // Nothing of the old booklet deleted nor changed, but the stamp.
    expect(tkSnapshot())->toBe($before)
        ->and(BookletMonth::query()->whereNull('taken_over_at')->count())->toBe(0)
        ->and(BookletEvaluation::query()->whereNull('taken_over_at')->count())->toBe(0)
        ->and(BookletVisit::withTrashed()->count())->toBe(2);

    // The apprentice's drawing shared by the centre and the company pages is never deleted while one refers to it.
    Storage::fake('local');
    Storage::disk('local')->put('tenants/x/booklet_signatures/jan-a.png', 'png');
    FollowUpPage::query()->where('part', 'centre')->update(['trainee_signature_path' => null]);
    FollowUpBooklets::deleteUnusedDrawings(['tenants/x/booklet_signatures/jan-a.png']);
    Storage::disk('local')->assertExists('tenants/x/booklet_signatures/jan-a.png');
});

it('runs twice without duplicates nor undoing what was done since', function () {
    ['c' => $c] = tkBooklet();
    Artisan::call('tms:booklets:migrate');
    CompanyPages::unvisa($c->dossier_id, $c->person_id, '2027-01', admin());
    FollowUpVisits::delete($c->dossier_id, $c->person_id, FollowUpVisit::query()->value('id'), admin());
    FollowUpLink::query()->whereNull('closed_at')->update(['closed_at' => now()]);

    Artisan::call('tms:booklets:migrate');

    expect(Artisan::output())->toContain('0 page(s) entreprise et 0 évaluation(s) entreprise reprises, 0 lien(s), 0 visite(s) et 0 envoi(s) automatique(s) repris')
        ->and(FollowUpPage::query()->where('part', 'company')->count())->toBe(2)
        ->and(CompanyPages::months($c->dossier_id, $c->person_id)[1]['page']['visa'])->toBeNull()
        ->and(FollowUpLink::query()->count())->toBe(4)
        ->and(FollowUpLink::query()->whereNull('closed_at')->count())->toBe(0)
        ->and(FollowUpVisit::query()->count())->toBe(0)
        ->and(FollowUpVisit::withTrashed()->count())->toBe(2)
        ->and(AutomationSend::query()->count())->toBe(6);
});

it('merges the pages and links of two sources of a month: one page, no signature lost, one open link', function () {
    // A dossier holds one candidature (unique index): a second source of the same month is
    // another booklet of the person taken over into the same parcours, offered here directly.
    ['c' => $c] = tkBooklet();
    Artisan::call('tms:booklets:migrate');
    // January: newer, an empty week and its own observations; February: the tutor signed on paper.
    FollowUpBooklets::importCompany($c->dossier_id, $c->person_id, [
        ['month' => '2027-01-01', 'observations' => ['w2' => 'Ponctuelle'], 'created_at' => '2027-01-31 09:00:00', 'updated_at' => '2027-02-10 09:00:00'],
        ['month' => '2027-02-01', 'tutor_paper' => true, 'created_at' => '2027-01-31 09:00:00', 'updated_at' => '2027-02-01 09:00:00'],
    ], []);
    // Its open tutor's link of February is newer than the one taken over: the older is closed.
    $newer = (string) Str::uuid7();
    FollowUpBooklets::importLinks($c->dossier_id, $c->person_id, [[
        'id' => $newer, 'month' => '2027-02-01', 'signer' => 'tutor', 'person_id' => (string) Str::uuid(), 'email' => 't@example.test', 'signer_name' => 'Paul MARTIN',
        'token_hash' => hash('sha256', 'autre'), 'expires_at' => '2027-03-10 22:59:59', 'sent_at' => null, 'closed_at' => null, 'email_status' => 'sent',
        'code_hash' => null, 'code_expires_at' => null, 'code_sent_at' => null, 'code_tries' => 0, 'created_by' => null,
        'created_at' => '2027-02-14 08:00:00', 'updated_at' => '2027-02-14 08:00:00',
    ]]);

    [$january, $february] = FollowUpPage::query()->where('part', 'company')->orderBy('month')->get()->all();
    expect(FollowUpPage::query()->where('part', 'company')->count())->toBe(2)
        ->and($january->observations)->toMatchArray(['w1' => 'Très investie', 'w2' => 'Ponctuelle'])
        ->and($january->entries)->toBe(['w1' => 'Mise en place', 'w2' => 'Service du midi'])
        ->and($january->trainee_signature_path)->toBe('tenants/x/booklet_signatures/jan-a.png')
        ->and($january->tutor_signature_path)->toBe('tenants/x/booklet_signatures/jan-t.png')
        ->and($january->visa_at)->not->toBeNull()
        ->and($february->trainee_signature_path)->toBe('tenants/x/booklet_signatures/feb-a.png')
        ->and($february->tutor_paper)->toBeTrue()
        ->and(FollowUpLink::query()->where('follow_up_page_id', $february->id)->where('signer', 'tutor')->whereNull('closed_at')->sole()->id)->toBe($newer)
        ->and(FollowUpLink::query()->where('follow_up_page_id', $february->id)->where('signer', 'tutor')->count())->toBe(2);

    // An older open link offered later is taken over closed.
    $older = (string) Str::uuid7();
    FollowUpBooklets::importLinks($c->dossier_id, $c->person_id, [[
        'id' => $older, 'month' => '2027-02-01', 'signer' => 'tutor', 'person_id' => (string) Str::uuid(), 'email' => 't@example.test', 'signer_name' => 'Paul MARTIN',
        'token_hash' => hash('sha256', 'ancienne'), 'expires_at' => '2027-03-10 22:59:59', 'sent_at' => null, 'closed_at' => null, 'email_status' => 'sent',
        'code_hash' => null, 'code_expires_at' => null, 'code_sent_at' => null, 'code_tries' => 0, 'created_by' => null,
        'created_at' => '2027-02-01 08:00:00', 'updated_at' => '2027-02-01 08:00:00',
    ]]);
    expect(FollowUpLink::query()->findOrFail($older)->closed_at)->not->toBeNull()
        ->and(FollowUpLink::query()->findOrFail($newer)->closed_at)->toBeNull();
});

it('leaves the booklet of a candidature without dossier, reports it, and takes it over when its dossier is created', function () {
    ['c' => $c] = tkBooklet();
    // As if its dossier did not exist yet.
    Candidature::query()->whereKey($c->id)->toBase()->update(['dossier_id' => null]);
    FollowUpPage::query()->delete();

    $this->artisan('tms:booklets:migrate')
        ->expectsOutputToContain("candidature {$c->number} sans dossier, 0 page(s) et 0 évaluation(s) centre gardées, 2 page(s) et 1 évaluation(s) entreprise, 4 lien(s) et 2 visite(s) gardés")
        ->assertSuccessful();
    expect(FollowUpPage::query()->count())->toBe(0)
        ->and(FollowUpLink::query()->count())->toBe(0)
        ->and(BookletMonth::query()->where('place', 'company')->whereNull('taken_over_at')->count())->toBe(2);

    $c = $c->fresh();
    $defaults = app(DossierCreation::class)->defaults($c);
    $dossierId = app(DossierCreation::class)->create($c, [...$defaults, 'session_id' => null, 'funding' => [...$defaults['funding'], 'funding_type_id' => crmItem(ReferenceList::FundingType, 'OPCO')->id, 'amount' => '6000.00']], admin());

    expect(FollowUpPage::query()->where('part', 'company')->where('dossier_id', $dossierId)->count())->toBe(2)
        ->and(FollowUpLink::query()->count())->toBe(4)
        ->and(FollowUpVisit::withTrashed()->where('dossier_id', $dossierId)->count())->toBe(2)
        ->and(BookletMonth::query()->where('place', 'company')->whereNull('taken_over_at')->count())->toBe(0);
});

it('ticks « Livret de suivi » on the training when the centre part is taken over at the dossier creation', function () {
    $c = bookletApprentice(followUpBooklet: false);
    Candidature::query()->whereKey($c->id)->toBase()->update(['dossier_id' => null]);
    tkRow('booklet_months', $c, ['month' => '2027-01-01', 'place' => 'centre', 'apprentice_entries' => ['w1' => 'Cours de cuisine']]);

    $c = $c->fresh();
    $defaults = app(DossierCreation::class)->defaults($c);
    $dossierId = app(DossierCreation::class)->create($c, [...$defaults, 'session_id' => null, 'funding' => [...$defaults['funding'], 'funding_type_id' => crmItem(ReferenceList::FundingType, 'OPCO')->id, 'amount' => '6000.00']], admin());

    expect(FollowUpPage::query()->where('part', 'centre')->where('dossier_id', $dossierId)->count())->toBe(1)
        ->and((bool) DB::table('trainings')->where('id', $c->training_id)->value('follow_up_booklet'))->toBeTrue();
});

it('reports a candidature in the trash as not taken over, until restored, never once taken over', function () {
    ['c' => $c] = tkBooklet();
    FollowUpPage::query()->delete();
    $c->delete();

    $this->artisan('tms:booklets:migrate')
        ->expectsOutputToContain("candidature {$c->number} à la corbeille : 0 page(s) et 0 évaluation(s) centre, 2 page(s) et 1 évaluation(s) entreprise, 4 lien(s) et 2 visite(s) non repris")
        ->assertSuccessful();
    expect(FollowUpLink::query()->count())->toBe(0);

    $c->restore();
    $this->artisan('tms:booklets:migrate')->assertSuccessful();
    expect(FollowUpLink::query()->count())->toBe(4);

    $c->delete();
    $this->artisan('tms:booklets:migrate')->doesntExpectOutputToContain('à la corbeille')->assertSuccessful();
});

it('leaves an anonymised candidature out', function () {
    ['c' => $c] = tkBooklet();
    FollowUpPage::query()->delete();
    Candidature::query()->whereKey($c->id)->toBase()->update(['anonymised_at' => now()]);

    $this->artisan('tms:booklets:migrate')->assertSuccessful();

    expect(FollowUpPage::query()->count())->toBe(0)
        ->and(FollowUpLink::query()->count())->toBe(0)
        ->and(FollowUpVisit::withTrashed()->count())->toBe(0);
});
