<?php

use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CentrePdf;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Support/lot2a.php';
require_once __DIR__.'/../../Support/planning.php';
require_once __DIR__.'/../../Support/signing.php';
require_once __DIR__.'/../../Support/journal.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows the séances of the month in the booklet of the trainee, and when it can be visaed', function () {
    ['seances' => [$one, $two], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-20']);
    app(SeanceJournals::class)->saveWork($one, 'Entrées froides', [], 0, sjUser());
    sjAttend($one, $lea);

    $this->actingAs(admin(true))->get("/livrets/{$lea->dossier_id}/{$lea->person_id}?onglet=centre")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('months.0.month', '2026-10')
        ->has('months.0.journal.rows', 1)
        ->where('months.0.journal.rows.0.work', 'Entrées froides')
        ->where('months.0.journal.pending', 1)
        ->where('months.0.visa_from', '2026-10-20'));
});

it('has the trainee sign on the screen what is displayed: a month changed meanwhile is refused', function () {
    ['seances' => [$one], 'enrolments' => [$lea]] = sjGroup();
    app(SeanceJournals::class)->saveWork($one, 'Entrées froides', [], 0, sjUser());
    sjAttend($one, $lea);
    $url = "/livrets/{$lea->dossier_id}/{$lea->person_id}/mois/2026-10/apprenant/signature";
    $read = MonthJournal::one($lea->dossier_id, $lea->person_id, '2026-10')['fingerprint'];
    app(SeanceJournals::class)->saveWork($one, 'Entrées chaudes', [], 1, sjUser());
    $this->actingAs(admin(true));

    $this->post($url, ['drawing' => sigDrawing(), 'fingerprint' => $read])->assertStatus(409);
    expect(Storage::disk('local')->allFiles())->toBe([]);
    $this->post($url, ['drawing' => sigDrawing(), 'fingerprint' => MonthJournal::one($lea->dossier_id, $lea->person_id, '2026-10')['fingerprint']])->assertRedirect();
    expect(FollowUpPage::query()->sole()->journal['signed'][0]['work'])->toBe('Entrées chaudes');
});

it('prints the complete séances, then what was added after the signature, never what is out of the visa', function () {
    ['seances' => [$one, $two, $three, $four], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08']);
    $journals = app(SeanceJournals::class);
    $journals->saveWork($one, 'Entrées froides', [], 0, sjUser());
    $journals->saveObservation($one, $lea->dossier_id, $lea->person_id, 'Bonne <b>organisation</b>', sjUser());
    $journals->saveWork($four, 'Travail du groupe', [], 0, sjUser());
    foreach ([$one, $two, $three] as $s) {
        sjAttend($s, $lea);
    }
    sjAttend($four, $lea, 'absent', null, 'Rendez-vous médical');
    CentrePages::markTraineePaper($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    $journals->saveWork($two, 'Cuissons', [], 0, sjUser());
    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    $journals->saveWork($three, 'Hors du visa', [], 0, sjUser());

    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $html = '';
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) use (&$html) {
        $html .= collect($request->data())->firstWhere('filename', 'index.html')['contents'] ?? '';

        return Http::response('%PDF-1.7 centre', 200, ['Content-Type' => 'application/pdf']);
    }]);
    app(CentrePdf::class)->pdf($lea->dossier_id, $lea->person_id);
    expect($html)->toContain('Entrées froides')->toContain('Bonne &lt;b&gt;organisation')->toContain('05/10/2026')
        ->toContain('Ajouté après la signature')->toContain('Cuissons')->toContain('Absent')
        ->not->toContain('Hors du visa')->not->toContain('Travail du groupe')->not->toContain('médical');
});
