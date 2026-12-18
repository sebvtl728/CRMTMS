<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Gdpr\PersonDataExport;
use App\Modules\Crm\Permissions as CrmPermissions;
use App\Modules\Crm\Public\FicheLinks;
use App\Modules\Questionnaires\Campaigns\SurveyLaunch;
use App\Modules\Questionnaires\Results\SurveyOverview;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Trainers\Trainers;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/surveys.php';

beforeEach(function () {
    svSetUp();
    Queue::fake();
});

/** Two ended sessions with a hot questionnaire: A in Hôtellerie-restauration, B in Métiers supports. */
function rsSessions(): array
{
    [$a] = svSession('2026-08-31');
    [$b] = svSession('2026-08-20', ['Blanc' => null]);
    $b->forceFill(['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id])->save();
    app(SurveyLaunch::class)->launch($a->id, 'hot', admin());
    app(SurveyLaunch::class)->launch($b->id, 'hot', admin());

    return [$a, $b];
}

it('offers four scopes on the questionnaires results', function () {
    expect(CorePermissions::scopesFor('questionnaires.view'))->toBe([AccessScope::Own, AccessScope::Das, AccessScope::All, AccessScope::Trainer]);
});

it('limits the results and their export to the DAS of the user', function () {
    [$a] = rsSessions();
    $user = l2User(['questionnaires.view' => AccessScope::Das]);
    followDas($user, crmItem(ReferenceList::Das, 'Hôtellerie-restauration'));
    $this->actingAs($user);

    $this->get('/qualite/questionnaires?from=2026-08-01&to=2026-08-31')->assertInertia(fn (Assert $p) => $p
        ->has('rows', 1)->where('rows.0.session_id', $a->id)->has('training_options', 1));
    $csv = $this->get('/qualite/questionnaires/export?from=2026-08-01&to=2026-08-31')->streamedContent();
    expect(substr_count(trim($csv), "\r\n"))->toBe(1);
});

it('limits the results to the sessions of the trainer', function () {
    [, $b] = rsSessions();
    $user = l2User(['questionnaires.view' => AccessScope::Trainer]);
    $trainer = Trainers::forUser($user) ?? Trainers::ensureForUser($user);
    $seance = plSeance(plModule($b), '2026-08-19');
    Seance::query()->whereKey($seance->id)->update(['trainer_id' => $trainer->id]);
    $this->actingAs($user);

    $this->get('/qualite/questionnaires?from=2026-08-01&to=2026-08-31')->assertInertia(fn (Assert $p) => $p
        ->has('rows', 1)->where('rows.0.session_id', $b->id));
});

it('keeps the Qualiopi measures on the whole organisme', function () {
    rsSessions();

    expect(SurveyOverview::rows(['from' => '2026-08-01', 'to' => '2026-08-31']))->toHaveCount(2);
});

it('keeps a trainer trainer-only with the questionnaires on his séances', function () {
    $user = l2User([SessionsPermissions::SEANCES_VIEW => AccessScope::Trainer, 'questionnaires.view' => AccessScope::Trainer]);

    expect(Scopes::trainerOnly($user))->toBeTrue();
});

it('still requires « Tout » for the GDPR export', function () {
    $grants = [CrmPermissions::GDPR => null];
    foreach ([...CrmPermissions::views(), ...FicheLinks::exportPermissions()] as $permission) {
        $grants[$permission] = null;
    }

    expect(PersonDataExport::allowedFor(l2User($grants)))->toBeTrue()
        ->and(PersonDataExport::allowedFor(l2User([...$grants, 'questionnaires.view' => AccessScope::Das])))->toBeFalse();
});
