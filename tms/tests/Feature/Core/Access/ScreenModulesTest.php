<?php

use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\ScreenModule;

it('files every permission under one of the five modules', function () {
    $orphans = array_values(array_filter(Permissions::all(), fn (string $p) => Permissions::screenModule($p) === null));
    expect($orphans)->toBe([]);
});

it('files the groups of each module in the order of the screen', function () {
    expect(array_keys(Permissions::groupsOf(ScreenModule::Formations)))->toBe(['Catalogue', 'Candidats', 'Infos collectives', 'Données sensibles des candidats', 'Sessions et inscriptions', 'Dossiers', 'Planning et présences', 'Formateurs et salles', 'Livrets', 'Documents', 'Réglages des formations'])
        ->and(array_keys(Permissions::groupsOf(ScreenModule::Finances)))->toBe(['Factures', 'Règlements et financeurs', 'Marchés publics', 'Réglages de facturation et des marchés'])
        ->and(array_keys(Permissions::groupsOf(ScreenModule::Qualite)))->toBe(['Qualiopi', 'Questionnaires', 'RGPD'])
        ->and(Permissions::screenModule('crm.gdpr'))->toBe(ScreenModule::Qualite)
        ->and(Permissions::groupsOf(ScreenModule::Admin)['Utilisateurs et rôles'])->toBe(['users.manage', 'roles.manage'])
        ->and(Permissions::screenModule('crm.export'))->toBe(ScreenModule::Crm);
});

it('declares the prerequisite of each right', function () {
    expect(Permissions::requires('crm.quotes.update'))->toBe('crm.quotes.view')
        ->and(Permissions::requires('sessions.attendance.manage'))->toBe('sessions.seances.view')
        ->and(Permissions::requires('crm.import'))->toBeNull()
        ->and(Permissions::dependents('crm.activities.view'))->toEqualCanonicalizing(['crm.activities.update', 'crm.activities.delete', 'crm.activities.team']);
});

it('keeps every prerequisite inside the catalogue and the same module', function () {
    foreach (Permissions::all() as $p) {
        $r = Permissions::requires($p);
        if ($r === null) {
            continue;
        }
        expect(in_array($r, Permissions::all(), true))->toBeTrue("{$p} → {$r} hors catalogue")
            ->and(Permissions::screenModule($r))->toBe(Permissions::screenModule($p));
    }
});

it('gives every system role defaults that satisfy the prerequisites', function () {
    foreach (Role::cases() as $role) {
        $defaults = Permissions::defaultsFor($role);
        foreach ($defaults as $p) {
            $r = Permissions::requires($p);
            expect($r === null || in_array($r, $defaults, true))->toBeTrue("{$role->value}: {$p} sans {$r}");
        }
    }
});
