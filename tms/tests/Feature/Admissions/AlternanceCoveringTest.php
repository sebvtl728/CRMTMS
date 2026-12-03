<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Core\Companies\Company;
use App\Modules\Sessions\Public\Paperwork;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
});

it('tells the dossiers whose contract covers a period, with their apprentice', function () {
    $c = bookletApprentice(); // contract 04/01/2027 – 31/03/2027, with a dossier

    expect(Paperwork::alternanceCovering('2027-02-01', '2027-02-28'))->toBe([$c->dossier_id => $c->person_id])
        ->and(Paperwork::alternanceCovering('2026-12-01', '2027-01-04'))->toBe([$c->dossier_id => $c->person_id])
        ->and(Paperwork::alternanceCovering('2027-04-01', '2027-04-30'))->toBe([])
        ->and(Paperwork::alternanceCovering('2026-12-01', '2026-12-31'))->toBe([]);

    AlternanceContract::query()->where('candidature_id', $c->id)->update(['ends_on' => '2027-01-31']);
    expect(Paperwork::alternanceCovering('2027-02-01', '2027-02-28'))->toBe([]);
});
