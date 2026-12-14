<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Marches\Region\RegionEnrolments;
use App\Modules\Marches\Region\RegionEntryForm;
use App\Modules\Marches\Region\RegionEntryForms;
use App\Modules\Marches\Region\RegionFile;
use App\Modules\Sessions\Dossiers\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/region.php';

beforeEach(function () {
    rgSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-03-02 10:00', 'Europe/Paris'));
});
afterEach(fn () => rgTearDown());

/** Three trainees of a Région lot, the first two complete. */
function riSetUp(): array
{
    [$c, $l, $session, $e] = rgFunded(
        [rgTrainee('Du;pont'), rgTrainee('Nowak', ['first_name' => 'Łukasz']), rgTrainee('Incomplet')],
        ['reference' => '2026-FOR-012'],
        ['region_agora' => false],
    );
    rgAction($l, $session);
    foreach ([$e[0], $e[1]] as $enrolment) {
        rgCompleteForm(RegionEntryForms::open(RegionEnrolments::find($enrolment->dossier_id, $enrolment->id)));
    }
    RegionEntryForm::query()->where('enrolment_id', $e[0]->id)->update(['street_label' => "de la\nPaix"]);

    return [$c, $l, $session, $e];
}

/** @return list<list<string>> */
function riRows(string $body): array
{
    $text = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');

    return array_map(fn (string $l) => explode(';', $l), explode("\r\n", rtrim($text, "\r\n")));
}

it('writes the complete trainees of a lot in the Région format and marks them exported', function () {
    [$c, $l, , $e] = riSetUp();
    $this->actingAs(admin(twoFactor: true));

    $response = $this->get("/marches/{$c->id}/import-region.csv?lot={$l->id}&new=1")->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=windows-1252');
    $body = $response->getContent();

    expect($response->headers->get('Content-Disposition'))->toContain('import_stagiaires_2026-for-012_20270302.csv')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(str_starts_with($body, "\xEF\xBB\xBF"))->toBeFalse()
        ->and($body)->toContain("Cl\xE9 NIR\xA0;")
        ->and($body)->not->toContain('"')
        ->and(substr($body, -2))->toBe("\r\n");

    $rows = riRows($body);
    expect($rows)->toHaveCount(3)
        ->and(implode(';', $rows[0]))->toBe(implode(';', RegionFile::HEADER))
        ->and(array_map('count', $rows))->toBe([58, 58, 58]);
    $names = array_column(array_slice($rows, 1), 5);
    $firsts = array_column(array_slice($rows, 1), 7);
    expect($names)->toContain('Du pont')
        ->and($firsts)->toContain('Lukasz')
        ->and(collect(array_slice($rows, 1))->pluck(13)->all())->toContain('de la Paix');

    expect(RegionEntryForm::query()->whereNotNull('exported_at')->count())->toBe(2);
    $audit = AuditLog::query()->where('event', 'marches.region.exported')->sole();
    expect($audit->new_values)->toEqual(['lot_id' => $l->id, 'rows' => 2])
        ->and(json_encode($audit->toArray()))->not->toContain('Nowak');

    $this->get("/marches/{$c->id}/import-region.csv?lot={$l->id}&new=1")->assertStatus(422);
    expect(riRows($this->get("/marches/{$c->id}/import-region.csv?new=0")->getContent()))->toHaveCount(3);

    $this->delete("/marches/{$c->id}/region-forms/{$e[1]->id}/exported")->assertRedirect();
    expect(RegionEntryForm::query()->where('enrolment_id', $e[1]->id)->value('exported_at'))->toBeNull()
        ->and(riRows($this->get("/marches/{$c->id}/import-region.csv?new=1")->getContent()))->toHaveCount(2)
        ->and(AuditLog::query()->where('event', 'marches.region.unmarked')->count())->toBe(1);
});

it('refuses a reader, hides the commitment out of reach and without Région export', function () {
    [$c, $l, , $e] = riSetUp();

    $this->actingAs(rgUser(['marches.view' => null]))->get("/marches/{$c->id}/import-region.csv")->assertForbidden();
    $this->actingAs(rgUser(['marches.view' => null]))->delete("/marches/{$c->id}/region-forms/{$e[0]->id}/exported")->assertForbidden();
    $this->actingAs(rgUser(['marches.view' => AccessScope::Own, 'marches.manage' => AccessScope::Own]))->get("/marches/{$c->id}/import-region.csv")->assertNotFound();

    $this->actingAs(admin(twoFactor: true));
    $this->get("/marches/{$c->id}/import-region.csv?lot=".Str::uuid7())->assertNotFound();
    $c->update(['region_export' => false]);
    $this->get("/marches/{$c->id}/import-region.csv")->assertNotFound();
});

it('writes the file with a number of queries independent of the trainees', function () {
    [$c, , $session, $e] = riSetUp();
    $this->actingAs(admin(twoFactor: true));
    $count = function () use ($c): int {
        RegionEntryForm::query()->update(['exported_at' => null]);
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get("/marches/{$c->id}/import-region.csv?new=1")->assertOk()->getContent();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count();
    $few = $count();

    $dossier = Dossier::query()->findOrFail($e[0]->dossier_id);
    foreach (['Trois', 'Quatre', 'Cinq', 'Six'] as $name) {
        $enrolment = l2Enrol($dossier, $session, rgTrainee($name));
        rgCompleteForm(RegionEntryForms::open(RegionEnrolments::find($enrolment->dossier_id, $enrolment->id)));
    }

    $count(); // first reading of the new forms stamps their completed_at once (grouped update)

    expect($count())->toBe($few);
});
