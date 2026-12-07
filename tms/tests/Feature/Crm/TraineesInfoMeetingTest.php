<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Permissions as CrmPermissions;
use App\Modules\Crm\Public\Trainees;

require_once __DIR__.'/../Admissions/Support/admissions.php';

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('finds similar people without creating anyone', function () {
    $lea = makePerson('Durand', ['first_name' => 'Léa', 'email' => 'lea@example.test']);

    $rows = app(Trainees::class)->similar(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea@example.test']);

    expect(array_column($rows, 'id'))->toBe([$lea->id])
        ->and(app(Trainees::class)->similar(['first_name' => 'Hugo', 'last_name' => 'Zébulon', 'email' => 'hugo@example.test']))->toBe([]);
});

it('creates a trainee with an address and a training profile', function () {
    $level = crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)');
    $id = app(Trainees::class)->create([
        'first_name' => 'Léa', 'last_name' => 'Martin', 'mobile' => '06 11 22 33 44', 'is_individual' => true,
        'address_line1' => '3 rue des Lilas', 'postal_code' => '69001', 'city' => 'Lyon',
        'education_level_id' => $level->id,
    ]);

    expect(app(Trainees::class)->comparable($id))
        ->toMatchArray(['address_line1' => '3 rue des Lilas', 'city' => 'Lyon', 'education_level_id' => $level->id]);
});

it('completes the blanks and replaces only the chosen fields', function () {
    $this->actingAs(admin());
    $lea = makePerson('Durand', ['first_name' => 'Léa', 'email' => 'old@example.test', 'mobile' => null]);
    $trainees = app(Trainees::class);

    expect($trainees->complete($lea->id, ['email' => 'new@example.test', 'mobile' => '0611223344'], [], admin()))->toBeTrue();
    expect($lea->fresh()->email)->toBe('old@example.test')->and($lea->fresh()->mobile)->not->toBeNull();

    $trainees->complete($lea->id, ['email' => 'new@example.test'], ['email'], admin());
    expect($lea->fresh()->email)->toBe('new@example.test');

    $journal = json_encode(AuditLog::query()->where('auditable_id', $lea->id)->get()->toArray(), JSON_UNESCAPED_UNICODE);
    expect($journal)->not->toContain('new@example.test')->and($journal)->toContain('donnée personnelle');
});

it('changes nothing for a user who may not update that record', function () {
    $owner = admin();
    $lea = makePerson('Durand', ['first_name' => 'Léa', 'mobile' => null, 'responsible_user_id' => $owner->id, 'created_by' => $owner->id]);
    $user = adUser([CrmPermissions::FICHES_VIEW => AccessScope::Own, CrmPermissions::FICHES_UPDATE => AccessScope::Own]);

    expect(app(Trainees::class)->complete($lea->id, ['mobile' => '0611223344'], [], $user))->toBeFalse()
        ->and($lea->fresh()->mobile)->toBeNull()
        ->and(app(Trainees::class)->mayUpdate($lea->id, $user))->toBeFalse()
        ->and(app(Trainees::class)->mayUpdate($lea->id, admin()))->toBeTrue();
});

it('adds a DAS to a person', function () {
    $lea = makePerson('Durand');
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration');

    app(Trainees::class)->addDas($lea->id, $das->id);

    expect($lea->fresh()->das()->pluck('reference_items.id')->all())->toBe([$das->id]);
});
