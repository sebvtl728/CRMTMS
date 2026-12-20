<?php

use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use App\Modules\Sessions\Booklets\Journal\SeanceObservation;
use App\Modules\Sessions\Gdpr\BookletAnonymisation;
use App\Modules\Sessions\Gdpr\FicheReferences;
use App\Modules\Sessions\Gdpr\PersonSessionsExport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Support/lot2a.php';
require_once __DIR__.'/../../Support/planning.php';
require_once __DIR__.'/../../Support/journal.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-31 10:00', 'Europe/Paris'));
    ['seances' => [$this->seance, $this->second], 'enrolments' => [$this->lea, $this->noe]] = sjGroup(['Durand', 'Petit'], ['2026-10-05', '2026-10-06']);
    $journals = app(SeanceJournals::class);
    foreach ([$this->lea, $this->noe] as $e) {
        sjAttend($this->seance, $e);
        sjAttend($this->second, $e, 'absent');
        $journals->saveObservation($this->seance, $e->dossier_id, $e->person_id, 'Suivi de '.$e->person_id, sjUser());
    }
    $journals->saveWork($this->seance, 'Entrées froides', [], 0, sjUser());
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('wipes the observations of an anonymised person, the frozen ones too, and keeps the work of the group on the séance', function () {
    foreach ([$this->lea, $this->noe] as $e) {
        CentrePages::markTraineePaper($e->dossier_id, $e->person_id, '2026-10', sjUser());
        CentrePages::visa($e->dossier_id, $e->person_id, '2026-10', sjUser());
    }

    BookletAnonymisation::scrub([$this->lea->person_id]);

    expect(SeanceObservation::query()->pluck('person_id')->all())->toBe([$this->noe->person_id])
        ->and(SeanceJournal::query()->sole()->work)->toBe('Entrées froides');
    $page = fn ($e) => FollowUpPage::query()->where('person_id', $e->person_id)->sole();
    expect(json_encode($page($this->lea)->journal))->not->toContain('Suivi de')->not->toContain('absent')

        ->and($page($this->lea)->journal['signed'][0]['work'])->toBeNull()
        ->and($page($this->lea)->journal['signed'][0]['seance_id'])->toBe($this->seance->id)
        ->and(json_encode($page($this->noe)->journal))->toContain('Suivi de');
});

it('exports the observations and the frozen séances of a person', function () {
    CentrePages::markTraineePaper($this->lea->dossier_id, $this->lea->person_id, '2026-10', sjUser());

    $export = PersonSessionsExport::for($this->lea->person_id);

    expect($export['observations_seances'])->toBe([['date' => '2026-10-05', 'observation' => 'Suivi de '.$this->lea->person_id]])
        ->and($export['livrets'][0]['seances'])->toHaveCount(2)
        ->and($export['livrets'][0]['seances'][0])->toMatchArray(['date' => '2026-10-05', 'travail' => 'Entrées froides', 'observation' => 'Suivi de '.$this->lea->person_id]);
});

it('moves the observations and the frozen séances to the kept person on a merge, losing none', function () {
    $keep = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand-Martin']);
    SeanceObservation::query()->create(['seance_id' => $this->seance->id, 'dossier_id' => $this->lea->dossier_id, 'person_id' => $keep->id, 'text' => 'Déjà là']);
    FollowUpPage::query()->create(['dossier_id' => $this->lea->dossier_id, 'person_id' => $keep->id, 'part' => FollowUpPage::CENTRE, 'month' => '2026-10-01', 'entries' => ['w1' => 'Texte']]);
    CentrePages::markTraineePaper($this->lea->dossier_id, $this->lea->person_id, '2026-10', sjUser());
    $signed = FollowUpPage::query()->where('person_id', $this->lea->person_id)->sole();

    FicheReferences::merge('person', $keep->id, $this->lea->person_id);

    expect(SeanceObservation::query()->where('person_id', $keep->id)->sole()->text)->toBe("Déjà là\nSuivi de ".$this->lea->person_id)
        ->and(SeanceObservation::query()->where('person_id', $this->lea->person_id)->exists())->toBeFalse();
    $page = FollowUpPage::query()->where('person_id', $keep->id)->sole();
    expect($page->trainee_paper)->toBeTrue()
        ->and($page->journal)->toEqual($signed->journal)->and($page->journal_hash)->toBe($signed->journal_hash)
        ->and(MonthJournal::covers($page, $this->seance->id))->toBeTrue();
});

it('sees an observation alone as linked data of a person', function () {
    $alone = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin']);
    expect(FicheReferences::linked('person', $alone->id))->toBeFalse();
    SeanceObservation::query()->create(['seance_id' => $this->seance->id, 'dossier_id' => $this->lea->dossier_id, 'person_id' => $alone->id, 'text' => 'x']);
    expect(FicheReferences::linked('person', $alone->id))->toBeTrue();
});
