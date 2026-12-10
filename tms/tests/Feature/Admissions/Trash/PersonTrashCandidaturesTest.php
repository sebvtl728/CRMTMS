<?php

use App\Modules\Admissions\Candidatures\Candidature;

require_once __DIR__.'/../Support/admissions.php';

beforeEach(function () {
    adSetUp();
    $this->admin = admin(twoFactor: true);
});

it('trashes the candidatures of a person sent to the trash, and brings them back with her', function () {
    $person = adPerson();
    $c = adCandidature(['person_id' => $person->id]);
    $other = adCandidature(['person_id' => adPerson('Martin')->id]);

    $this->actingAs($this->admin)->delete("/crm/people/{$person->id}")->assertRedirect();

    expect(Candidature::query()->find($c->id))->toBeNull()
        ->and(Candidature::withTrashed()->find($c->id)->trashed())->toBeTrue()
        ->and($other->fresh()->trashed())->toBeFalse();
    $this->actingAs($this->admin)->get('/admissions/candidatures?tab=all')->assertDontSee('C-2026-0001');

    $this->actingAs($this->admin)->post("/crm/people/{$person->id}/restore")->assertRedirect();

    expect($c->fresh()->trashed())->toBeFalse();
});

it('leaves in the trash a candidature trashed before the person', function () {
    $person = adPerson();
    $c = adCandidature(['person_id' => $person->id]);
    $this->travel(-1)->days();
    $c->delete();
    $this->travelBack();

    $this->actingAs($this->admin)->delete("/crm/people/{$person->id}")->assertRedirect();
    $this->actingAs($this->admin)->post("/crm/people/{$person->id}/restore")->assertRedirect();

    expect(Candidature::withTrashed()->find($c->id)->trashed())->toBeTrue();
});
