<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceJournals;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\Seance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Support/lot2a.php';
require_once __DIR__.'/../../Support/planning.php';
require_once __DIR__.'/../../Support/journal.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-31 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @return array<string, mixed> */
function mjMonth(Enrolment $e, string $month = '2026-10'): array
{
    return MonthJournal::one($e->dossier_id, $e->person_id, $month);
}

function mjWork(Seance $seance, ?string $work): void
{
    app(SeanceJournals::class)->saveWork($seance, $work, [], SeanceJournal::query()->where('seance_id', $seance->id)->value('revision') ?? 0, sjUser());
}

function mjSign(Enrolment $e, ?string $fingerprint, string $month = '2026-10'): bool
{
    return CentrePages::signTrainee($e->dossier_id, $e->person_id, $month, ['signed_at' => CarbonImmutable::now(), 'signature_path' => 'x.png',
        'signer_name' => 'Léa', 'ip' => '127.0.0.1', 'agent' => 'test', 'link_id' => null, 'fingerprint' => $fingerprint]);
}

/** @return list<string> */
function mjStates(array $rows): array
{
    return array_column($rows, 'state');
}

it('shows the work to the present ones, « absent » without any reason to the others', function () {
    ['seances' => [$one, $two], 'enrolments' => [$lea, $noe]] = sjGroup(['Durand', 'Petit'], ['2026-10-05', '2026-10-06']);
    mjWork($one, 'Entrées froides');
    sjAttend($one, $lea);
    sjAttend($one, $noe, 'excused', null, 'Rendez-vous médical');
    sjAttend($two, $lea);
    app(SeanceJournals::class)->saveObservation($one, $lea->dossier_id, $lea->person_id, 'Bonne organisation', sjUser());

    $month = mjMonth($lea);
    expect(mjStates($month['rows']))->toBe(['ok', 'work'])
        ->and($month['rows'][0])->toMatchArray(['date' => '2026-10-05', 'start' => '09:00', 'status' => 'present', 'work' => 'Entrées froides', 'observation' => 'Bonne organisation'])
        ->and($month['pending'])->toBe(1);

    $other = mjMonth($noe);
    expect($other['rows'][0])->toMatchArray(['status' => 'absent', 'work' => null, 'observation' => null, 'state' => 'ok'])
        ->and(json_encode($other))->not->toContain('médical')->not->toContain('excused')
        // His attendance misses on the second one: the trainer sees it, he does not.
        ->and(mjStates($other['rows']))->toBe(['ok', 'attendance'])
        ->and(MonthJournal::shown($other['rows']))->toHaveCount(1);
});

it('follows the corrections of the attendance until the trainee signs, never after', function () {
    ['seances' => [$one], 'enrolments' => [$lea, $noe]] = sjGroup(['Durand', 'Petit']);
    mjWork($one, 'Entrées froides');
    sjAttend($one, $lea, 'absent');
    sjAttend($one, $noe);
    expect(mjMonth($lea)['rows'][0]['work'])->toBeNull();
    sjAttend($one, $lea);
    expect(mjMonth($lea)['rows'][0]['work'])->toBe('Entrées froides');

    mjSign($lea, mjMonth($lea)['fingerprint']);
    sjAttend($one, $lea, 'absent');
    mjWork($one, 'Entrées chaudes');

    expect(mjMonth($lea)['rows'][0])->toMatchArray(['status' => 'present', 'work' => 'Entrées froides'])
        ->and(mjMonth($noe)['rows'][0]['work'])->toBe('Entrées chaudes')
        ->and(fn () => app(SeanceJournals::class)->saveObservation($one, $lea->dossier_id, $lea->person_id, 'Après', sjUser()))
        ->toThrow(UserFacingHttpException::class, SeanceJournals::SIGNED);
});

it('refuses the signature of a month changed since it was read', function () {
    ['seances' => [$one], 'enrolments' => [$lea]] = sjGroup();
    mjWork($one, 'Entrées froides');
    sjAttend($one, $lea);
    $read = mjMonth($lea)['fingerprint'];
    mjWork($one, 'Entrées chaudes');

    expect(fn () => mjSign($lea, $read))->toThrow(UserFacingHttpException::class, CentrePages::JOURNAL_CHANGED)
        ->and(fn () => mjSign($lea, null))->toThrow(UserFacingHttpException::class)
        ->and(FollowUpPage::query()->whereNotNull('trainee_signed_at')->exists())->toBeFalse()
        ->and(mjSign($lea, mjMonth($lea)['fingerprint']))->toBeTrue()
        ->and(FollowUpPage::query()->sole()->journal_hash)->toHaveLength(64);
});

it('does not cover an incomplete séance: completed later, it is added after the signature, then visaed', function () {
    ['seances' => [$one, $two], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-06']);
    mjWork($one, 'Entrées froides');
    sjAttend($one, $lea);
    sjAttend($two, $lea);
    mjSign($lea, mjMonth($lea)['fingerprint']);

    expect(array_column(mjMonth($lea)['rows'], 'seance_id'))->toBe([$one->id])
        ->and(mjStates(mjMonth($lea)['added']))->toBe(['work']);
    mjWork($two, 'Cuissons');
    expect(mjMonth($lea)['added'][0])->toMatchArray(['work' => 'Cuissons', 'state' => 'ok']);

    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    mjWork($two, 'Modifié');
    expect(mjMonth($lea)['added'][0]['work'])->toBe('Cuissons')
        ->and(mjMonth($lea)['outside'])->toBe([]);

    CentrePages::unvisa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    expect(mjMonth($lea)['added'][0]['work'])->toBe('Modifié')
        ->and(mjMonth($lea)['rows'][0]['work'])->toBe('Entrées froides');
});

it('visas only after the last séance of the month; a séance moved in afterwards is out of the visa', function () {
    ['seances' => [$one, $late, $next], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-30', '2026-11-05']);
    mjWork($one, 'Entrées froides');
    sjAttend($one, $lea);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-29 10:00', 'Europe/Paris'));
    expect(fn () => CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser()))->toThrow(UserFacingHttpException::class, '30/10/2026')
        ->and(mjMonth($lea)['pending'])->toBe(1);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-10 10:00', 'Europe/Paris'));
    mjWork($late, 'Cuissons');
    sjAttend($late, $lea);
    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    $next->forceFill(['date' => '2026-10-28'])->save();

    $month = mjMonth($lea);
    expect(array_column($month['rows'], 'seance_id'))->toBe([$one->id, $late->id])
        ->and(array_column($month['outside'], 'seance_id'))->toBe([$next->id]);

    // He signs after the visa: the copy of the visa is what he signs.
    mjSign($lea, $month['fingerprint']);
    expect(mjMonth($lea)['rows'])->toEqual($month['rows'])
        ->and(mjMonth($lea)['added'])->toBe([]);
});

it('leaves a month signed or visaed before the séances were in the booklet as it was', function () {
    ['seances' => [$one], 'enrolments' => [$lea]] = sjGroup();
    mjWork($one, 'Entrées froides');
    sjAttend($one, $lea);
    FollowUpPage::query()->create([...sjPair($lea), 'part' => 'centre', 'month' => '2026-10-01', 'trainee_signed_at' => now()]);

    expect(mjMonth($lea))->toMatchArray(['rows' => [], 'added' => [], 'outside' => [], 'pending' => 0, 'legacy' => true]);
    CentrePages::visa($lea->dossier_id, $lea->person_id, '2026-10', sjUser());
    expect(FollowUpPage::query()->sole()->journal)->toBeNull();
});

it('leaves out a cancelled séance, kept in what was signed', function () {
    ['seances' => [$one, $two], 'enrolments' => [$lea]] = sjGroup(['Durand'], ['2026-10-05', '2026-10-06']);
    foreach ([$one, $two] as $s) {
        mjWork($s, 'Travail');
        sjAttend($s, $lea);
    }
    $cancel = fn (Seance $s) => Seance::query()->whereKey($s->id)->update(['status' => 'cancelled', 'cancel_reason' => 'Motif']);
    $cancel($two);
    expect(mjMonth($lea)['rows'])->toHaveCount(1);
    mjSign($lea, mjMonth($lea)['fingerprint']);
    $cancel($one);
    expect(mjMonth($lea)['rows'])->toHaveCount(1);
});

it('reads the booklets of a whole group in a fixed number of queries', function () {
    $count = function (int $n): int {
        ['seances' => $seances, 'enrolments' => $enrolments] = sjGroup(array_map(fn (int $i) => "Nom{$i}", range(1, $n)), ['2026-10-05', '2026-10-06']);
        foreach ($enrolments as $e) {
            app(Attendances::class)->record($seances[0], $e->id, 'present', null, null);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        MonthJournal::forMany(array_map(sjPair(...), $enrolments), '2026-10-01', '2026-10-31');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    expect($count(6))->toBe($count(2));
});
