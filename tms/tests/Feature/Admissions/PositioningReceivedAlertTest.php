<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureListQuery;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Positioning\SendPositioningTest;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/positioning.php';

beforeEach(function () {
    adSetUp();
    fakeImportDisk();
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00', 'Europe/Paris'));
});

/** @return array{count: ?int, link: ?string} */
function praRow(User $user): array
{
    $row = collect(TodoSources::for($user))->firstWhere('key', 'admissions.positioning_received');

    return ['count' => $row['count'] ?? null, 'link' => $row['url'] ?? null];
}

/** $sender sends the test, the candidate hands the copy in; returns the candidature. */
function praReceived(User $sender): Candidature
{
    [$c, $test] = posCandidature();
    test()->actingAs($sender);
    posSend($c, $test)->assertRedirect();
    $token = null;
    Queue::assertPushed(SendPositioningTest::class, function (SendPositioningTest $job) use (&$token) {
        $token = $job->token;

        return true;
    });
    Auth::logout();
    test()->flushSession();
    test()->post("/test-positionnement/{$token}", ['files' => [UploadedFile::fake()->createWithContent('copie.pdf', POSITIONING_PDF)], 'done' => '1'])->assertRedirect();

    return $c->fresh();
}

it('alerts the user who sent the test once the candidate has sent it back, until the interview', function () {
    $sender = admin(twoFactor: true);
    $colleague = admin(twoFactor: true);
    $c = praReceived($sender);

    expect($c->status)->toBe(CandidatureStatus::PositioningReceived)
        ->and(praRow($sender)['count'])->toBe(1)
        ->and(praRow($sender)['link'])->toBe('/admissions/candidatures?etape=positioning_received&test_par='.$sender->id)
        ->and(praRow($colleague)['count'])->toBe(0);

    // The linked list shows the same candidature.
    $filters = CandidatureListQuery::filters(['etape' => 'positioning_received', 'test_par' => $sender->id]);
    expect(CandidatureListQuery::build($sender, $filters)->pluck('candidatures.id')->all())->toBe([$c->id])
        ->and(CandidatureListQuery::build($sender, ['test_par' => $colleague->id] + $filters)->count())->toBe(0);

    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Interview, $sender);
    expect(praRow($sender)['count'])->toBe(0);
});

it('never alerts a sender who can no longer see the candidature', function () {
    $sender = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null, Permissions::POSITIONING_MANAGE => null]);
    praReceived($sender);
    expect(praRow($sender)['count'])->toBe(1);

    $sender->roles()->firstOrFail()->revokePermissionTo(Permissions::CANDIDATURES_VIEW);
    expect(praRow($sender->fresh())['count'])->toBeNull();
});
