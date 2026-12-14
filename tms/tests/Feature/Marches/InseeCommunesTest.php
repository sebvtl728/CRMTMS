<?php

use App\Modules\Marches\Region\InseeCommunes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

afterEach(fn () => DB::connection('pgsql_owner')->table('insee_communes')->delete());

function sampleCommunes(): string
{
    return base_path('tests/Fixtures/insee_communes_sample.csv');
}

it('pads codes and skips duplicates', function () {
    expect(InseeCommunes::load(sampleCommunes()))->toBe(5)
        ->and(InseeCommunes::communesOf('01000'))->toBe([['insee_code' => '01053', 'name' => 'BOURG EN BRESSE']])
        ->and(InseeCommunes::communesOf('02300'))->toBe([['insee_code' => '02001', 'name' => 'ABBECOURT']])
        ->and(InseeCommunes::names('83400', '83069'))->toBe(['GIENS', 'HYERES'])
        ->and(InseeCommunes::communesOf('20000'))->toBe([['insee_code' => '2A004', 'name' => 'AJACCIO']]);
});

it('refuses a file without the expected header and keeps the table', function () {
    InseeCommunes::load(sampleCommunes());
    $bad = tempnam(sys_get_temp_dir(), 'insee');
    file_put_contents($bad, "INSEE;NOM\n01053;BOURG\n");

    expect(fn () => InseeCommunes::load($bad))->toThrow(RuntimeException::class);
    expect(DB::table('insee_communes')->count())->toBe(5);
    unlink($bad);
});

it('is read only for the application', function () {
    expect(fn () => DB::table('insee_communes')->insert(['insee_code' => '44109', 'name' => 'NANTES', 'postal_code' => '44000']))
        ->toThrow(QueryException::class);
});

it('checks known triplets in one query', function () {
    InseeCommunes::load(sampleCommunes());
    DB::enableQueryLog();

    $known = InseeCommunes::known([['01000', '01053', 'BOURG EN BRESSE'], ['83400', '83069', 'GIENS'], ['83400', '83069', 'TOULON']]);

    expect($known)->toBe(['01000|01053|BOURG EN BRESSE' => true, '83400|83069|GIENS' => true])
        ->and(DB::getQueryLog())->toHaveCount(1)
        ->and(InseeCommunes::known([]))->toBe([]);
});

it('loads through the command', function () {
    $this->artisan('tms:region:load-communes', ['file' => sampleCommunes()])
        ->expectsOutput('5 communes chargées.')
        ->assertSuccessful();
});
