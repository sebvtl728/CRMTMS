<?php

use App\Modules\Admissions\OnlineTests\OnlineAttempt;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Admissions\OnlineTests\OnlineTests;
use App\Modules\Admissions\OnlineTests\OnlineTestVersion;
use App\Modules\Core\Audit\AuditLog;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/Support.php';

beforeEach(fn () => adSetUp());

/** A candidate's attempt at the version of the test offered now. */
function otAttemptNow(OnlineTest $test, string $name): OnlineAttempt
{
    $c = adCandidature(['person_id' => adPerson($name, ['email' => strtolower($name).'@example.test'])->id, 'positioning_received_on' => null]);
    test()->actingAs(admin(twoFactor: true));
    test()->post("/admissions/candidatures/{$c->id}/positioning/link", ['online_test_id' => $test->id])->assertSessionHasNoErrors();
    $link = test()->get("/admissions/candidatures/{$c->id}")->original->getData()['page']['props']['positioning']['link'];
    Auth::logout();
    test()->flushSession();
    test()->postJson('/test-positionnement/'.substr($link['url'], -64).'/start')->assertOk();

    return OnlineAttempt::query()->where('candidature_id', $c->id)->sole();
}

/** A test published twice: version 1 (otContent, one attempt), version 2 (one question less). */
function otTwoVersions(): OnlineTest
{
    $test = otPublished();
    otAttemptNow($test, 'Durand');
    $content = otContent();
    array_pop($content['sections'][1]['questions']);
    app(OnlineTests::class)->update($test, ['content' => $content, 'time_limit_minutes' => 30], admin());
    app(OnlineTests::class)->publish($test, admin());

    return $test->refresh();
}

it('lists the versions of a test with their author, questions and candidates', function () {
    $test = otTwoVersions();
    $this->actingAs(admin(twoFactor: true))->get("/admissions/online-tests/{$test->id}/edit")
        ->assertInertia(fn (Assert $p) => $p
            ->has('versions', 2)
            ->where('versions.0.number', 2)->where('versions.0.current', true)->where('versions.0.questions', 6)->where('versions.0.attempts', 0)
            ->where('versions.1.number', 1)->where('versions.1.current', false)->where('versions.1.questions', 7)->where('versions.1.attempts', 1)
            ->where('versions.1.published_by', fn ($name) => is_string($name) && $name !== '')
            ->where('can.restore', true));
});

it('shows an old version read only', function () {
    $test = otTwoVersions();
    $v1 = OnlineTestVersion::query()->where('online_test_id', $test->id)->where('number', 1)->sole();

    $this->actingAs(admin(twoFactor: true))->get("/admissions/online-tests/{$test->id}/versions/{$v1->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->component('admissions/online-tests/version')
            ->where('version.number', 1)->where('version.current', false)->where('version.time_limit_minutes', 60)
            ->has('version.content.sections.1.questions', 5)
            ->where('test.title', 'Test tertiaire'));
});

it('restores an old version as a new published version, keeping the history', function () {
    $test = otTwoVersions();
    $v1 = OnlineTestVersion::query()->where('online_test_id', $test->id)->where('number', 1)->sole();
    $v2 = OnlineTestVersion::query()->where('online_test_id', $test->id)->where('number', 2)->sole();
    $attempt = otAttemptNow($test, 'Martin');
    expect($attempt->online_test_version_id)->toBe($v2->id);

    $user = admin(twoFactor: true);
    $this->actingAs($user)->post("/admissions/online-tests/{$test->id}/versions/{$v1->id}/restore")
        ->assertRedirect("/admissions/online-tests/{$test->id}/edit")
        ->assertSessionHas('status', 'Version 1 rétablie : elle est publiée en version 3.');

    $v3 = OnlineTestVersion::query()->where('online_test_id', $test->id)->where('number', 3)->sole();
    expect($v3->content)->toBe($v1->content)
        ->and($v3->time_limit_minutes)->toBe(60)
        ->and($v3->total_points)->toBe($v1->total_points)
        ->and($test->refresh()->current_version_id)->toBe($v3->id)
        ->and($test->draft_content)->toBe($v1->content)
        ->and($test->time_limit_minutes)->toBe(60)
        ->and($v2->refresh()->content)->not->toBe($v1->content)
        ->and($attempt->refresh()->online_test_version_id)->toBe($v2->id);

    $log = AuditLog::query()->where('event', 'online_test.version_restored')->sole();
    expect($log->auditable_id)->toBe($test->id)
        ->and($log->old_values)->toBe(['version' => 2])
        ->and($log->new_values)->toBe(['version' => 3, 'restored_from' => 1])
        ->and($log->user_id)->toBe($user->id);
});

it('refuses to restore the version already offered', function () {
    $test = otTwoVersions();

    $this->actingAs(admin(twoFactor: true))->post("/admissions/online-tests/{$test->id}/versions/{$test->current_version_id}/restore")
        ->assertStatus(409);
    expect(OnlineTestVersion::query()->where('online_test_id', $test->id)->count())->toBe(2);
});

it('answers 404 for a version of another test', function () {
    $test = otTwoVersions();
    $other = otPublished(['title' => 'Autre test']);

    $this->actingAs(admin(twoFactor: true));
    $this->get("/admissions/online-tests/{$test->id}/versions/{$other->current_version_id}")->assertNotFound();
    $this->post("/admissions/online-tests/{$test->id}/versions/{$other->current_version_id}/restore")->assertNotFound();
    $this->get("/admissions/online-tests/{$test->id}/versions/pas-un-uuid")->assertNotFound();
});

it('reserves versions and restoration to who manages the catalogue', function () {
    $test = otTwoVersions();
    $v1 = OnlineTestVersion::query()->where('online_test_id', $test->id)->where('number', 1)->sole();

    $this->actingAs(chargeRelations());
    $this->get("/admissions/online-tests/{$test->id}/versions/{$v1->id}")->assertForbidden();
    $this->post("/admissions/online-tests/{$test->id}/versions/{$v1->id}/restore")->assertForbidden();
});
