<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Gdpr\FicheReferences;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriodHost;
use App\Modules\Sessions\Planning\PlacementPeriods;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';

beforeEach(function () {
    plSetUp();
});

it('records the tutor of a trainee\'s placement and lists him in the rows', function () {
    $session = plSession();
    $durand = l2Enrol(l2Dossier(), $session, makePerson('Durand', ['first_name' => 'Léa']));
    $tutor = makePerson('Martin', ['first_name' => 'Paul', 'email' => 'paul.martin@exemple.fr']);
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage']);

    $this->actingAs(plManager())->put("/sessions/{$session->id}/placements/{$period->id}/hosts/{$durand->id}", [
        'organisation_id' => '', 'tutor_person_id' => $tutor->id, 'starts_on' => '', 'ends_on' => '',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(PlacementPeriodHost::query()->sole()->tutor_person_id)->toBe($tutor->id);
    $rows = PlacementPeriods::rows($session);
    expect($rows[0]['trainees'][0]['tutor'])->toBe(['id' => $tutor->id, 'label' => 'Paul Martin', 'email' => true]);

    $this->actingAs(plManager())->get("/sessions/{$session->id}")->assertInertia(fn (Assert $page) => $page
        ->where('planning.placements.0.trainees.0.tutor.label', 'Paul Martin'));

    // A tutor without e-mail, then none.
    $other = makePerson('Petit');
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => null, 'tutor_person_id' => $other->id, 'starts_on' => null, 'ends_on' => null]);
    expect(PlacementPeriods::rows($session)[0]['trainees'][0]['tutor']['email'])->toBeFalse();
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => null, 'tutor_person_id' => null, 'starts_on' => null, 'ends_on' => null]);
    expect(PlacementPeriods::rows($session)[0]['trainees'][0]['tutor'])->toBeNull();
});

it('refuses an unknown or trashed tutor but keeps the current one put in the trash', function () {
    $session = plSession();
    $durand = l2Enrol(l2Dossier(), $session, makePerson('Durand'));
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage']);
    $url = "/sessions/{$session->id}/placements/{$period->id}/hosts/{$durand->id}";

    $this->actingAs(plManager())->put($url, ['tutor_person_id' => '0195a0a0-0000-7000-8000-000000000000'])
        ->assertSessionHasErrors(['tutor_person_id' => 'Personne introuvable.']);
    $this->actingAs(plManager())->put($url, ['tutor_person_id' => 'pas-un-id'])
        ->assertSessionHasErrors(['tutor_person_id' => 'Personne introuvable.']);
    $gone = makePerson('Parti');
    $gone->delete();
    expect(fn () => PlacementPeriods::setHost($period, $durand, ['tutor_person_id' => $gone->id]))->toThrow(ValidationException::class);

    $tutor = makePerson('Martin');
    PlacementPeriods::setHost($period, $durand, ['tutor_person_id' => $tutor->id]);
    $tutor->delete();
    PlacementPeriods::setHost($period, $durand, ['tutor_person_id' => $tutor->id, 'starts_on' => '2026-09-22', 'ends_on' => '2026-09-23']);
    expect(PlacementPeriodHost::query()->sole()->tutor_person_id)->toBe($tutor->id);
});

it('keeps the tutor when the key is not sent', function () {
    $session = plSession();
    $durand = l2Enrol(l2Dossier(), $session, makePerson('Durand'));
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage']);
    $tutor = makePerson('Martin');
    PlacementPeriods::setHost($period, $durand, ['tutor_person_id' => $tutor->id]);
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => null, 'starts_on' => null, 'ends_on' => null]);

    expect(PlacementPeriodHost::query()->sole()->tutor_person_id)->toBe($tutor->id);
});

it('never deletes a placement whose booklet page is typed (409), deletes it with an empty page', function () {
    $session = plSession();
    $dossier = l2Dossier();
    $person = makePerson('Durand');
    l2Enrol($dossier, $session, $person);
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage']);
    $page = FollowUpPage::query()->create(['dossier_id' => $dossier->id, 'person_id' => $person->id, 'part' => FollowUpPage::PLACEMENT,
        'placement_period_id' => $period->id, 'entries' => ['missions' => 'Service en salle']]);

    $this->actingAs(plManager())->delete("/sessions/{$session->id}/placements/{$period->id}")
        ->assertStatus(409)->assertSee('Ce stage a un livret commencé : il ne se supprime plus.', false);
    expect(PlacementPeriod::query()->count())->toBe(1);

    // A signature on paper only is content too.
    $page->forceFill(['entries' => ['missions' => null], 'tutor_paper' => true])->save();
    $this->actingAs(plManager())->delete("/sessions/{$session->id}/placements/{$period->id}")->assertStatus(409);

    // A mark of the placement grid is content too.
    $page->forceFill(['tutor_paper' => false])->save();
    $mark = FollowUpEvaluation::query()->create(['dossier_id' => $dossier->id, 'person_id' => $person->id, 'skill_key' => str_repeat('a', 64),
        'side' => FollowUpPage::PLACEMENT, 'placement_period_id' => $period->id, 'level' => 'A']);
    $this->actingAs(plManager())->delete("/sessions/{$session->id}/placements/{$period->id}")->assertStatus(409);
    $mark->delete();

    $this->actingAs(plManager())->delete("/sessions/{$session->id}/placements/{$period->id}")->assertRedirect()
        ->assertSessionHas('status', 'Période de stage supprimée.');
    expect(PlacementPeriod::query()->count())->toBe(0)->and(FollowUpPage::query()->count())->toBe(0);
});

it('searches and creates the tutor for who plans the session', function () {
    $session = plSession();
    makePerson('Martin', ['first_name' => 'Paul']);

    $this->actingAs(plManager())->getJson("/sessions/{$session->id}/placements/people?q=mart")->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('personnes.0.last_name', 'Martin');
    $id = $this->actingAs(plManager())->postJson("/sessions/{$session->id}/placements/people", ['last_name' => 'Bernard', 'first_name' => 'Anne', 'email' => 'anne@exemple.fr'])
        ->assertCreated()->json('id');
    expect(Person::query()->find($id)?->email)->toBe('anne@exemple.fr');
    $this->actingAs(plManager())->postJson("/sessions/{$session->id}/placements/people", ['last_name' => 'Bernard', 'first_name' => 'Anne', 'email' => 'anne@exemple.fr'])
        ->assertStatus(409)->assertJsonPath('duplicates.0.id', $id);
    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::SEANCES_VIEW]))
        ->getJson("/sessions/{$session->id}/placements/people?q=mart")->assertForbidden();
});

it('creates the host entreprise on the spot, reports a similar one and refuses a known SIRET', function () {
    $session = plSession();
    $url = "/sessions/{$session->id}/placements/organisations";

    $id = $this->actingAs(plManager())->postJson($url, ['name' => 'Brasserie du Port', 'postal_code' => '44000', 'city' => 'Nantes', 'siret' => '732 829 320 00074'])
        ->assertCreated()->assertJsonPath('label', 'Brasserie du Port')->json('id');
    $created = Organisation::query()->findOrFail($id);
    expect($created->siret)->toBe('73282932000074')->and($created->city)->toBe('Nantes');

    $this->actingAs(plManager())->postJson($url, ['name' => 'Brasserie du Port', 'city' => 'Nantes'])
        ->assertStatus(409)->assertJsonPath('duplicates.0.id', $id);
    $this->actingAs(plManager())->postJson($url, ['name' => 'Brasserie du Port', 'city' => 'Nantes', 'confirm_duplicate' => true])
        ->assertCreated();
    $this->actingAs(plManager())->postJson($url, ['name' => 'Autre', 'siret' => '73282932000074', 'confirm_duplicate' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('siret');
    $this->actingAs(plManager())->postJson($url, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->actingAs(userWithPermissions([Permissions::SESSIONS_VIEW, Permissions::SEANCES_VIEW]))
        ->postJson($url, ['name' => 'Interdite'])->assertForbidden();
    expect(Organisation::query()->where('name', 'Interdite')->exists())->toBeFalse();
});

it('names the tutor to the CRM: kept by an import undo, repointed by a merge', function () {
    $session = plSession();
    $durand = l2Enrol(l2Dossier(), $session, makePerson('Durand'));
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage']);
    $tutor = makePerson('Martin');
    $kept = makePerson('Martin', ['first_name' => 'Paul']);
    PlacementPeriods::setHost($period, $durand, ['tutor_person_id' => $tutor->id]);

    expect(FicheReferences::linked('person', $tutor->id))->toBeTrue();
    FicheReferences::merge('person', $kept->id, $tutor->id);
    expect(PlacementPeriodHost::query()->sole()->tutor_person_id)->toBe($kept->id);
});

it('freezes the entreprise and the tutor once the tutor signed the placement page, not the dates', function () {
    $session = plSession();
    $dossier = l2Dossier();
    $person = makePerson('Durand');
    $durand = l2Enrol($dossier, $session, $person);
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage']);
    $tutor = makePerson('Martin');
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id]);
    $page = FollowUpPage::query()->create(['dossier_id' => $dossier->id, 'person_id' => $person->id, 'part' => FollowUpPage::PLACEMENT,
        'placement_period_id' => $period->id]);

    // The trainee's signature alone freezes nothing.
    $page->forceFill(['trainee_paper' => true])->save();
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => $host->id, 'tutor_person_id' => makePerson('Autre')->id]);
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id]);

    $page->forceFill(['tutor_paper' => true])->save();
    $message = 'Le tuteur a signé le livret de ce stage : l\'entreprise et le tuteur ne changent plus.';
    expect(fn () => PlacementPeriods::setHost($period, $durand, ['organisation_id' => $host->id, 'tutor_person_id' => makePerson('Autre')->id]))
        ->toThrow(UserFacingHttpException::class, $message)
        ->and(fn () => PlacementPeriods::setHost($period, $durand, ['organisation_id' => null, 'tutor_person_id' => $tutor->id]))
        ->toThrow(UserFacingHttpException::class, $message)
        ->and(fn () => PlacementPeriods::removeHost($period, $durand))
        ->toThrow(UserFacingHttpException::class, $message);
    $this->actingAs(plManager())->delete("/sessions/{$session->id}/placements/{$period->id}/hosts/{$durand->id}")
        ->assertStatus(409)->assertSee('Le tuteur a signé le livret de ce stage', false);

    // The dates may still change, entreprise and tutor kept (or not sent).
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id, 'starts_on' => '2026-09-22', 'ends_on' => '2026-09-24']);
    PlacementPeriods::setHost($period, $durand, ['organisation_id' => $host->id, 'starts_on' => null, 'ends_on' => null]);
    expect(PlacementPeriodHost::query()->sole()->tutor_person_id)->toBe($tutor->id);
});
