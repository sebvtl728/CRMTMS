<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Brochures;
use App\Modules\Catalogue\Brochures\Brochure;
use App\Modules\Catalogue\CatalogueServiceProvider;
use App\Modules\Catalogue\Training;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\Trash\TrashList;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Core\Trash\TrashSources;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/brochures.php';

beforeEach(function () {
    inTenant();
    fakeImportDisk();
    CatalogueServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->admin = admin(twoFactor: true);
    $this->actingAs($this->admin);
});

function ctgRestore(string $key, string $id): ?string
{
    return (TrashSources::get($key)->restore)($id, test()->admin);
}

function ctgRefusal(string $key, string $id): string
{
    try {
        ctgRestore($key, $id);
    } catch (UserFacingHttpException $e) {
        expect($e->getStatusCode())->toBe(409);

        return $e->getMessage();
    }
    throw new RuntimeException('No refusal.');
}

it('restores a training with its brochure links, which a trashed training does not carry meanwhile', function () {
    $training = brochureTraining('HACCP');
    $brochure = depositBrochure('Plaquette HACCP', ['training_ids' => [$training->id]]);
    $training->delete();

    expect(app(Brochures::class)->forTrainings([$training->id]))->toBe([])
        ->and(array_column(app(TrashList::class)->page('catalogue.training', null, null, null)['rows'], 'title'))->toBe(['HACCP']);

    // Editing the brochure meanwhile keeps the link of the trashed training.
    $this->put("/catalogue/brochures/{$brochure->id}", ['title' => 'Plaquette HACCP', 'training_ids' => [], 'das_ids' => []])->assertRedirect();

    expect(ctgRestore('catalogue.training', $training->id))->toBe(route('catalogue.show', $training->id));
    expect(array_column(app(Brochures::class)->forTrainings([$training->id]), 'brochure_id'))->toBe([$brochure->id]);
});

it('refuses a training whose code or source identifier a live training took', function () {
    $old = Training::query()->create(['title' => 'HACCP', 'code' => 'HAC1', 'das_id' => brochureDas()]);
    $old->delete();
    Training::query()->create(['title' => 'HACCP bis', 'code' => 'HAC1', 'das_id' => brochureDas()]);
    expect(ctgRefusal('catalogue.training', $old->id))->toBe('Une autre formation utilise déjà le code « HAC1 ».');

    $imported = Training::query()->create(['title' => 'Incendie', 'das_id' => brochureDas()]);
    $imported->forceFill(['source_system' => 'formevol', 'source_id' => '42'])->save();
    $imported->delete();
    Training::query()->create(['title' => 'Incendie bis', 'das_id' => brochureDas()])->forceFill(['source_system' => 'formevol', 'source_id' => '42'])->save();
    expect(ctgRefusal('catalogue.training', $imported->id))->toBe('Une autre formation vient déjà du même import (identifiant « 42 »).');
});

it('restores a brochure, and never purges the catalogue', function () {
    $brochure = depositBrochure('Plaquette HACCP');
    $brochure->delete();
    $training = brochureTraining('HACCP');
    $training->delete();

    expect(array_column(app(TrashList::class)->page('catalogue.brochure', null, null, null)['rows'], 'title'))->toBe(['Plaquette HACCP']);
    ctgRestore('catalogue.brochure', $brochure->id);
    expect(Brochure::query()->find($brochure->id))->not->toBeNull();
    $brochure->delete();

    $this->travelTo(CarbonImmutable::parse(TrashRetention::SINCE, 'Europe/Paris')->addMonths(13));
    $this->artisan('tms:trash:purge')->assertSuccessful();
    expect(Brochure::withTrashed()->find($brochure->id))->not->toBeNull()
        ->and(Training::withTrashed()->find($training->id))->not->toBeNull();

    expect(fn () => ctgRestore('catalogue.brochure', $brochure->id))->toThrow(UserFacingHttpException::class, TrashRetention::GONE);
});
