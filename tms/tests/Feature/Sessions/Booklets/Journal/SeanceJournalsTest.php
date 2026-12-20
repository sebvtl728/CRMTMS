<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\Journal\SeanceJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use App\Modules\Sessions\Booklets\Journal\SeanceObservation;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Planning\Seances;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Support/lot2a.php';
require_once __DIR__.'/../../Support/planning.php';
require_once __DIR__.'/../../Support/journal.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('writes the work and the competences of a séance once for the group, never the text in the audit log', function () {
    ['seances' => [$seance]] = sjGroup();
    $user = sjUser();

    $journal = app(SeanceJournals::class)->saveWork($seance, '  Entrées froides : taillages  ', [sjKey(), str_repeat('a', 64)], 0, $user);

    expect($journal?->work)->toBe('Entrées froides : taillages')
        ->and($journal->competences)->toBe([sjKey()])
        ->and($journal->revision)->toBe(1)
        ->and($journal->updated_by)->toBe($user->id)
        ->and(AuditLog::query()->get()->toJson())->not->toContain('taillages');
    // Nothing typed, nothing created.
    ['seances' => [$other]] = sjGroup();
    expect(app(SeanceJournals::class)->saveWork($other, ' ', [], 0, $user))->toBeNull()
        ->and(SeanceJournal::query()->where('seance_id', $other->id)->exists())->toBeFalse();
});

it('refuses a séance to come, a cancelled one and a text too long', function () {
    ['seances' => [$past, $future]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-16']);
    $journals = app(SeanceJournals::class);

    expect(fn () => $journals->saveWork($future, 'Texte', [], 0, sjUser()))->toThrow(UserFacingHttpException::class, SeanceJournals::FUTURE)
        ->and(fn () => $journals->saveWork($past, str_repeat('a', 2001), [], 0, sjUser()))->toThrow(ValidationException::class);
    Seance::query()->whereKey($past->id)->update(['status' => 'cancelled', 'cancel_reason' => 'Formateur absent']);
    expect(fn () => $journals->saveWork($past, 'Texte', [], 0, sjUser()))->toThrow(UserFacingHttpException::class, SeanceJournals::CANCELLED);
});

it('warns the second person who saves the same séance: nothing is overwritten', function () {
    ['seances' => [$seance]] = sjGroup();
    $journals = app(SeanceJournals::class);
    $journals->saveWork($seance, 'Premier', [], 0, sjUser());

    expect(fn () => $journals->saveWork($seance, 'Second', [], 0, sjUser()))->toThrow(UserFacingHttpException::class)
        ->and(SeanceJournal::query()->sole()->work)->toBe('Premier')
        ->and($journals->saveWork($seance, 'Premier, complété', [], 1, sjUser())?->revision)->toBe(2);
});

it('keeps one short observation per trainee, refused once his month is visaed', function () {
    ['seances' => [$seance], 'enrolments' => [$lea]] = sjGroup();
    $journals = app(SeanceJournals::class);
    $journals->saveObservation($seance, $lea->dossier_id, $lea->person_id, 'Bonne organisation', sjUser());
    $journals->saveObservation($seance, $lea->dossier_id, $lea->person_id, 'Très bonne organisation', sjUser());

    expect(SeanceObservation::query()->sole()->text)->toBe('Très bonne organisation')
        ->and(AuditLog::query()->get()->toJson())->not->toContain('onne organisation')
        ->and(fn () => $journals->saveObservation($seance, $lea->dossier_id, $lea->person_id, str_repeat('a', 501), sjUser()))->toThrow(ValidationException::class);

    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    expect(fn () => $journals->saveObservation($seance, $lea->dossier_id, $lea->person_id, null, sjUser()))
        ->toThrow(UserFacingHttpException::class, SeanceJournals::VISAED);
    CentrePages::unvisa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    $journals->saveObservation($seance, $lea->dossier_id, $lea->person_id, ' ', sjUser());
    expect(SeanceObservation::query()->count())->toBe(0);
});

it('refuses a person who is not expected at the séance with a booklet', function () {
    ['seances' => [$seance]] = sjGroup();
    ['enrolments' => [$stranger]] = sjGroup(['Petit']);

    expect(fn () => app(SeanceJournals::class)->saveObservation($seance, $stranger->dossier_id, $stranger->person_id, 'Texte', sjUser()))
        ->toThrow(ValidationException::class);
});

it('marks the whole group: the present ones without a mark, the others named then replaced on demand', function () {
    ['seances' => [$seance], 'enrolments' => [$lea, $noe, $ines]] = sjGroup(['Durand', 'Petit', 'Roux']);
    sjAttend($seance, $lea);
    sjAttend($seance, $noe, 'partial', 60);
    sjAttend($seance, $ines, 'absent');
    $journals = app(SeanceJournals::class);
    $grid = app(FollowUpGrid::class);
    $journals->mark($seance, sjKey(), 'ECA', sjPair($noe), false, sjUser());

    $conflicts = $journals->mark($seance, sjKey(), 'A', null, false, sjUser());

    $level = fn ($e) => $grid->marksMany([sjPair($e)])[$e->dossier_id.'|'.$e->person_id][sjKey()] ?? null;
    expect($conflicts)->toBe(['Léa Petit'])
        ->and($level($lea))->toBe('A')
        ->and($level($noe))->toBe('ECA')
        ->and($level($ines))->toBeNull()
        ->and($journals->mark($seance, sjKey(), 'A', null, true, sjUser()))->toBe([])
        ->and($level($noe))->toBe('A');
});

it('marks nobody before the attendance, nor an absent trainee', function () {
    ['seances' => [$seance], 'enrolments' => [$lea]] = sjGroup();
    $journals = app(SeanceJournals::class);

    expect(fn () => $journals->mark($seance, sjKey(), 'A', sjPair($lea), false, sjUser()))->toThrow(ValidationException::class)
        ->and(fn () => $journals->mark($seance, sjKey(), 'A', null, false, sjUser()))->toThrow(ValidationException::class);
    sjAttend($seance, $lea, 'excused');
    expect(fn () => $journals->mark($seance, sjKey(), 'A', sjPair($lea), false, sjUser()))->toThrow(ValidationException::class);
});

it('takes the last documented séance of the module, and says which past ones are to fill', function () {
    ['seances' => [$one, $two, $three, $future]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-06', '2026-10-07', '2026-10-20']);
    $journals = app(SeanceJournals::class);
    $journals->saveWork($one, 'Entrées froides', [sjKey()], 0, sjUser());

    expect($journals->previous($three)?->work)->toBe('Entrées froides')
        ->and($journals->previous($one))->toBeNull()
        ->and(array_keys($journals->toFill(Seance::query()->get())))->toEqualCanonicalizing([$two->id, $three->id]);
});

it('never deletes a séance whose booklet is filled', function () {
    ['seances' => [$seance]] = sjGroup();
    app(SeanceJournals::class)->saveWork($seance, 'Entrées froides', [], 0, sjUser());

    expect(Seances::hasAttendance($seance->id))->toBeTrue()
        ->and(fn () => app(Seances::class)->delete($seance))->toThrow(UserFacingHttpException::class);
});
