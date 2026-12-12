<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Marches\Orientation\Followups;
use App\Modules\Sessions\Enrolments\Enrolments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Europe/Paris'));
});

/** A trainee funded by the lot of a commitment of $responsible, whose session ended on $endsOn. */
function fuTrainee(string $responsibleId, string $endsOn, string $name): array
{
    $c = mkCommitment(['responsible_user_id' => $responsibleId, 'reference' => 'REF-'.$name]);
    $lot = mkLot($c, 10);
    $starts = CarbonImmutable::parse($endsOn)->subDays(10)->toDateString();
    [$e] = cnFunded($c, $lot, l2Session(null, ['starts_on' => $starts, 'ends_on' => $endsOn, 'planned_hours' => '35']), [$name]);

    return [$c, $e];
}

it('reminds the six-month follow-ups of the trainees of my commitments, from six to eighteen months after their exit', function () {
    $me = admin();
    [$c, $due] = fuTrainee($me->id, '2026-05-10', 'Durand');
    fuTrainee($me->id, '2026-07-20', 'Récent');
    fuTrainee($me->id, '2025-05-01', 'Ancien');
    [, $done] = fuTrainee($me->id, '2026-05-11', 'Suivi');
    app(Enrolments::class)->recordSituations($done->fresh(), ['followup_situation_id' => crmItem(ReferenceList::ExitSituation, 'Emploi')->id, 'followup_on' => '2026-11-20']);
    fuTrainee(admin()->id, '2026-05-10', 'Autre');

    $pending = Followups::pending($me);

    expect($pending)->toHaveCount(1)
        ->and($pending[0])->toMatchArray([
            'enrolment_id' => $due->id, 'person_label' => 'Test Durand', 'commitment_id' => $c->id,
            'commitment_label' => 'Formations qualifiantes hôtellerie 2027', 'lot_label' => 'Lot 1 : Lot unique', 'exit_on' => '2026-05-10',
            'url' => "/dossiers/{$due->dossier_id}",
        ]);
    expect(collect(TodoSources::for($me))->firstWhere('key', 'marches.followups'))
        ->toMatchArray(['group' => 'Marchés', 'label' => 'Suivis à 6 mois de stagiaires de marché à renseigner', 'count' => 1, 'url' => '/marches/suivis']);
});

it('lists the follow-ups on the page « Suivis à 6 mois » in a fixed number of queries', function () {
    $me = admin(twoFactor: true);
    fuTrainee($me->id, '2026-05-10', 'Durand');
    $count = function () use ($me): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Followups::pending($me);

        return count(DB::getQueryLog());
    };
    $one = $count();
    fuTrainee($me->id, '2026-05-12', 'Petit');
    fuTrainee($me->id, '2026-05-14', 'Martin');
    expect($count())->toBe($one);

    $this->actingAs($me)->get('/marches/suivis')->assertOk()->assertInertia(fn ($p) => $p
        ->component('marches/followups')->has('followups', 3)->where('followups.0.person_label', 'Test Durand'));
});
