<?php

use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingModule;
use App\Modules\Catalogue\TrainingProgramme;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use Tests\Support\RecordingPdfRenderer;

beforeEach(function () {
    CapFormationReferenceSeeder::run(tenant());
    $this->renderer = new RecordingPdfRenderer;
    app()->instance(PdfRenderer::class, $this->renderer);
});

/** 7 h / 2 jours, 4,5 h en centre / 2,5 h en entreprise, modules de 4 h et 3 h. */
function hoursTraining(): Training
{
    $training = Training::query()->create([
        'title' => 'Hygiène alimentaire',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'duration_hours' => '7.00',
        'duration_days' => '2.00',
        'centre_hours' => '4.50',
        'company_hours' => '2.50',
        'objectives' => ['Appliquer le plan de maîtrise sanitaire'],
    ]);
    TrainingModule::query()->create(['training_id' => $training->id, 'position' => 0, 'title' => 'Les dangers', 'duration_hours' => '4.00', 'content' => 'Microbiologie']);
    TrainingModule::query()->create(['training_id' => $training->id, 'position' => 1, 'title' => 'Les bonnes pratiques', 'duration_hours' => '3.00']);

    return $training;
}

it('renders the programme without any duration: training, split nor modules, the rest unchanged', function () {
    $training = hoursTraining();

    expect(app(Trainings::class)->programmeWithoutHours($training->id))->toBe('%PDF-1.7 programme:Hygiène alimentaire');

    $html = (string) $this->renderer->htmlOf('programme:Hygiène alimentaire');
    expect($html)
        ->toContain('Les dangers')->toContain('Les bonnes pratiques')->toContain('Microbiologie')
        ->toContain('Appliquer le plan de maîtrise sanitaire')
        ->not->toContain('Durée')->not->toContain('Répartition')
        ->not->toContain('7 h')->not->toContain('2 jour')
        ->not->toContain('4,5 h')->not->toContain('2,5 h')
        ->not->toContain('4 h')->not->toContain('3 h');
});

it('keeps every duration on the programme of the catalogue', function () {
    $training = hoursTraining();

    app(TrainingProgramme::class)->pdf($training);

    expect((string) $this->renderer->htmlOf('programme:Hygiène alimentaire'))
        ->toContain('7 h - 2 jour(s)')
        ->toContain('4,5 h en centre - 2,5 h en entreprise')
        ->toContain('(4 h)')->toContain('(3 h)');
});

it('has no programme for an unknown training', function () {
    expect(app(Trainings::class)->programmeWithoutHours('0195d3a0-0000-7000-8000-000000000000'))->toBeNull()
        ->and(app(Trainings::class)->programmeWithoutHours('pas-un-uuid'))->toBeNull();
});
