<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Permissions;

it('registers marches.view and marches.manage as scoped rights', function () {
    expect(Permissions::VIEW)->toBe('marches.view')
        ->and(Permissions::MANAGE)->toBe('marches.manage')
        ->and(CorePermissions::isScoped(Permissions::VIEW))->toBeTrue()
        ->and(CorePermissions::isScoped(Permissions::MANAGE))->toBeTrue()
        ->and(CorePermissions::label(Permissions::VIEW)['label'])->toBe('Consulter les marchés publics')
        ->and(CorePermissions::label(Permissions::MANAGE)['label'])->toBe('Gérer les marchés publics');
});

it('gives the administrator and the direction both rights on the whole organisme', function () {
    foreach ([admin(), direction()] as $user) {
        expect($user->can(Permissions::VIEW))->toBeTrue()
            ->and($user->can(Permissions::MANAGE))->toBeTrue()
            ->and(Scopes::of($user, Permissions::MANAGE))->toBe(AccessScope::All);
    }
});

it('gives a responsable DAS both rights on his DAS', function () {
    $user = userWithRole(Role::ResponsableDas);
    expect($user->can(Permissions::VIEW))->toBeTrue()
        ->and($user->can(Permissions::MANAGE))->toBeTrue()
        ->and(Scopes::of($user, Permissions::VIEW))->toBe(AccessScope::Das)
        ->and(Scopes::of($user, Permissions::MANAGE))->toBe(AccessScope::Das);
});

it('gives an assistant the view right only, on the whole organisme', function () {
    $user = assistant();
    expect($user->can(Permissions::VIEW))->toBeTrue()
        ->and($user->can(Permissions::MANAGE))->toBeFalse()
        ->and(Scopes::of($user, Permissions::VIEW))->toBe(AccessScope::All);
});

/** @return array<string, mixed> label => meta */
function mkItems(ReferenceList $list): array
{
    return ReferenceItem::query()->where('list', $list)->orderBy('position')->get()
        ->mapWithKeys(fn (ReferenceItem $i) => [$i->label => $i->meta])->all();
}

it('seeds the commitment types, billing modes and pricing units with their meta', function () {
    CapFormationReferenceSeeder::run(tenant());

    expect(array_keys(mkItems(ReferenceList::CommitmentType)))->toBe(['Marché', 'Accord-cadre', 'Convention / subvention', 'Aide individuelle'])
        ->and(mkItems(ReferenceList::CommitmentBillingMode))->toBe([
            'Par dossier' => ['billing' => 'dossier'],
            'Global par lot' => ['billing' => 'lot_hours'],
            'Forfait par place' => ['billing' => 'per_place'],
            'Avance – acomptes – solde' => ['billing' => 'schedule'],
        ])
        ->and(mkItems(ReferenceList::PricingUnit))->toBe([
            'Heure stagiaire' => ['unit' => 'hour'],
            'Place' => ['unit' => 'place'],
            'Forfait' => ['unit' => 'flat'],
            'Session (forfait)' => ['unit' => 'session'],
        ]);
});
