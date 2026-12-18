<?php

use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\Role;
use Illuminate\Support\Facades\Route;

const SETTINGS_RIGHTS = [
    'settings.security', 'settings.mail_templates', 'settings.document_texts', 'settings.automation',
    'settings.custom_fields', 'settings.gdpr', 'settings.sandbox', 'crm.settings', 'sessions.settings',
    'admissions.settings', 'finance.settings', 'marches.settings',
];

dataset('settings screens', [
    ['admin.security.', 'settings.security'], ['admin.mail-templates.', 'settings.mail_templates'],
    ['admin.document-texts.', 'settings.document_texts'], ['admin.automation.', 'settings.automation'],
    ['admin.custom-fields.', 'settings.custom_fields'], ['crm.gdpr.retention', 'settings.gdpr'],
    ['admin.sandbox.', 'settings.sandbox'], ['admin.crm-settings.', 'crm.settings'],
    ['admin.abandon-rule.', 'sessions.settings'], ['admin.booklet.', 'admissions.settings'],
    ['finance.settings.', 'finance.settings'], ['admin.marches-settings.', 'marches.settings'],
]);

it('guards every former settings screen by its own right', function (string $prefix, string $right) {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), $prefix));
    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain("can:{$right}")->not->toContain('can:settings.manage');
    }
})->with('settings screens');

it('opens the security page with settings.security alone', function () {
    $this->actingAs(userWithPermissions(['settings.security']))->get('/admin/security')->assertOk();
    $this->actingAs(userWithPermissions(['settings.mail_templates']))->get('/admin/security')->assertForbidden();
});

it('names settings.manage nowhere but the catalogue', function () {
    $hits = [];
    foreach (['app', 'routes', 'resources/js'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = $file->getPathname();
            if (str_ends_with($path, 'Core/Access/Permissions.php')) {
                continue;
            }
            if (str_contains((string) file_get_contents($path), 'settings.manage')) {
                $hits[] = str_replace(base_path().'/', '', $path);
            }
        }
    }
    expect($hits)->toBe([]);
});

it('gives the twelve settings rights to the administrator only', function () {
    foreach (Role::cases() as $role) {
        $held = array_values(array_intersect(SETTINGS_RIGHTS, Permissions::defaultsFor($role)));
        expect($held)->toBe($role === Role::AdminOrganisme ? SETTINGS_RIGHTS : [], $role->value);
    }
});

it('warns a role without 2FA holding the security, GDPR or sandbox right', function () {
    expect(Permissions::TWO_FACTOR_ADVISED)->toContain('settings.security', 'settings.gdpr', 'settings.sandbox')
        ->not->toContain('settings.manage')
        ->and(array_keys(Permissions::WARNINGS))->toContain('settings.security', 'settings.gdpr', 'settings.sandbox')
        ->not->toContain('settings.manage');
});
