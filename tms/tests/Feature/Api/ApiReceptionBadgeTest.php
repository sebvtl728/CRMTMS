<?php

use App\Modules\Admissions\ApiReceptions\ApiReception;
use App\Modules\Admissions\Permissions;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\Access\AccessScope;

require_once __DIR__.'/Support/api.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/../Sessions/Support/lot2a.php';

it('counts the pending receptions in the menu until each one is handled', function () {
    apiSetUp();
    plSetUp($this->tenant);
    ApiSwitches::set('trainee_lists.receive', true, $this->admin);
    $training = l2Training();
    apiPost('listes-stagiaires', apiKey(['trainee_lists.receive']), ['formation_id' => $training->id, 'stagiaires' => [
        ['prenom' => 'Léa', 'nom' => 'Martin', 'email' => 'lea@example.org'], ['prenom' => 'Karim', 'nom' => 'Benali', 'email' => 'karim@example.org'],
    ]])->assertCreated();
    $reviewer = admin(twoFactor: true);
    $badge = fn ($user, int $count) => $this->actingAs($user)->get('/settings/profile')->assertOk()
        ->assertInertia(fn ($page) => $page->where('api_receptions_badge', $count));

    $badge($reviewer, 2);
    $this->post('/admissions/recues-api/'.ApiReception::query()->firstOrFail()->id.'/validate')->assertRedirect();
    $badge($reviewer, 1);

    // Outside the DAS of the training, or without the right: no alert.
    $badge(l2User([Permissions::API_RECEPTIONS_REVIEW => AccessScope::Das]), 0);
    $badge(l2User([Permissions::CANDIDATURES_VIEW => AccessScope::All]), 0);
});
