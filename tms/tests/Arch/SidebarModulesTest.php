<?php

use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\ScreenModule;

/**
 * The rights guarding each section of the sidebar, read from the source.
 *
 * @return array<string, list<string>>
 */
function sidebarPermissions(): array
{
    $source = (string) file_get_contents(base_path('resources/js/components/app-sidebar.tsx'));
    $sections = [];
    foreach (['commercialNavItems', 'trainingNavItems', 'financeNavItems', 'qualityNavItems', 'adminNavItems'] as $array) {
        $start = strpos($source, "const {$array}");
        expect($start, $array)->not->toBeFalse();
        $end = strpos($source, '];', $start);
        preg_match_all("/permission: '([a-z_.]+)'/", substr($source, $start, $end - $start), $m);
        $sections[$array] = $m[1];
    }

    return $sections;
}

it('files each sidebar entry in the section of its module', function () {
    $expected = ['commercialNavItems' => ScreenModule::Crm, 'trainingNavItems' => ScreenModule::Formations, 'financeNavItems' => ScreenModule::Finances, 'qualityNavItems' => ScreenModule::Qualite, 'adminNavItems' => ScreenModule::Admin];
    foreach (sidebarPermissions() as $array => $permissions) {
        foreach ($permissions as $p) {
            expect(Permissions::screenModule($p), "{$array}: {$p}")->toBe($expected[$array]);
        }
    }
});

it('guards every sidebar entry by a right of the catalogue', function () {
    foreach (sidebarPermissions() as $array => $permissions) {
        foreach ($permissions as $p) {
            expect(Permissions::all(), "{$array}: {$p}")->toContain($p);
        }
    }
    expect(file_get_contents(base_path('resources/js/components/app-sidebar.tsx')))->not->toContain('settings.manage');
});

it('shows the info meetings in « Formation »', function () {
    expect(sidebarPermissions()['trainingNavItems'])->toContain('admissions.info_meetings.view');
});
