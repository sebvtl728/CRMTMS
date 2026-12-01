<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Gdpr\Consent;
use App\Modules\Crm\Import\ImportBatch;
use App\Modules\Crm\Import\ImportRow;
use App\Modules\Crm\Import\ImportTarget;
use App\Modules\Crm\Import\ImportWatchdog;
use App\Modules\Crm\Import\RunImport;
use App\Modules\Crm\Import\UndoImport;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Timeline\Note;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    fakeImportDisk();
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->user = chargeRelations();
    $this->actingAs($this->user);
});

it('undoes an import: created fiches go to the trash, updated ones stay', function () {
    $existing = Organisation::query()->create(['name' => 'Hôtel du Lac', 'siret' => '73282932000074']);
    $batch = runImport("Raison sociale;SIRET;Ville\nHôtel du Lac;73282932000074;Annecy\nGarage Martin;;Pau\nCafé des Arts;;Paris\n", ImportTarget::Organisations, ['strategy' => 'merge']);
    expect([$batch->created, $batch->updated])->toBe([2, 1]);

    $this->travel(1)->minutes();
    UndoImport::dispatch($batch->id, $this->user->id);

    expect($batch->refresh()->status)->toBe(ImportBatch::UNDONE)
        ->and($batch->undone_at)->not->toBeNull()
        ->and(Organisation::query()->pluck('name')->all())->toBe(['Hôtel du Lac'])
        ->and(Organisation::onlyTrashed()->orderBy('name')->pluck('name')->all())->toBe(['Café des Arts', 'Garage Martin'])
        // Updated, not created: left as it is (nothing is restored either).
        ->and($existing->refresh()->city)->toBe('Annecy');

    $audit = AuditLog::query()->where('event', 'crm.import_undone')->sole();
    expect($audit->new_values)->toEqualCanonicalizing(['removed' => 2, 'kept' => 0])
        ->and($audit->user_id)->toBe($this->user->id)
        ->and(AuditLog::query()->where('event', 'deleted')->where('auditable_type', 'organisation')->count())->toBe(2);
});

it('keeps a fiche modified since the import', function () {
    $batch = runImport("Raison sociale;Ville\nGarage Martin;Pau\nCafé des Arts;Paris\n", ImportTarget::Organisations);

    $this->travel(5)->minutes();
    $garage = Organisation::query()->where('name', 'Garage Martin')->sole();
    $garage->update(['city' => 'Tarbes']);

    UndoImport::dispatch($batch->id);

    expect(Organisation::query()->pluck('name')->all())->toBe(['Garage Martin'])
        ->and(Organisation::onlyTrashed()->pluck('name')->all())->toBe(['Café des Arts'])
        ->and(rowMessages($batch, 2))->toBe([UndoImport::KEPT_MODIFIED])
        ->and($batch->refresh()->options['undo'])->toEqualCanonicalizing(['removed' => 1, 'kept' => 1]);
});

it('undoes contacts with their entreprise', function () {
    $known = Organisation::query()->create(['name' => 'Hôtel Bellevue', 'siret' => '73282932000074']);
    $batch = runImport('contacts.xlsx', ImportTarget::Affiliations);
    expect(Affiliation::query()->count())->toBe(3);

    $this->travel(1)->minutes();
    UndoImport::dispatch($batch->id);

    expect(Person::query()->count())->toBe(0)
        ->and(Affiliation::query()->count())->toBe(0)
        // The entreprise known before the import is kept; the one it created is not.
        ->and(Organisation::query()->pluck('id')->all())->toBe([$known->id])
        ->and($batch->refresh()->status)->toBe(ImportBatch::UNDONE);
});

it('undoes imported notes', function () {
    Organisation::query()->create(['name' => 'Hôtel du Lac', 'siret' => '73282932000074']);
    $batch = runImport("SIRET;Note\n73282932000074;Premier échange\n", ImportTarget::Notes);
    expect(Note::query()->count())->toBe(1);

    UndoImport::dispatch($batch->id);

    expect(Note::query()->count())->toBe(0)
        ->and(Note::onlyTrashed()->count())->toBe(1);
});

it('recomputes the last contact when imported notes are undone', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-13 09:00:00'));
    $org = Organisation::query()->create(['name' => 'Hôtel du Lac', 'siret' => '73282932000074']);
    $person = makePerson('Roux');
    affiliate($person, $org);
    $earlier = new Note(['body' => 'Appel manuel']);
    $earlier->notable()->associate($org);
    $earlier->created_at = Carbon::parse('2026-10-01 10:00:00');
    $earlier->save();
    $personNote = new Note(['body' => 'Rendez-vous']);
    $personNote->notable()->associate($person);
    $personNote->created_at = Carbon::parse('2026-10-05 15:00:00');
    $personNote->save();
    DB::table('people')->where('id', $person->id)->update(['last_contact_at' => null]);
    DB::table('organisations')->where('id', $org->id)->update(['last_contact_at' => '2026-10-01 10:00:00']);

    $batch = runImport("SIRET;Date;Note\n73282932000074;12/11/2026 16:30;Échange importé\n", ImportTarget::Notes);
    expect($org->refresh()->last_contact_at?->toDateTimeString())->toBe('2026-11-12 16:30:00');

    $this->travel(1)->minutes();
    UndoImport::dispatch($batch->id);

    // Back to the latest remaining contact: the note of its active contact.
    expect(Note::query()->count())->toBe(2)
        ->and($org->refresh()->last_contact_at?->toDateTimeString())->toBe('2026-10-05 15:00:00')
        ->and($person->refresh()->last_contact_at)->toBeNull();
});

it('empties the last contact when the only notes were imported then undone', function () {
    Organisation::query()->create(['name' => 'Hôtel du Lac', 'siret' => '73282932000074']);
    $batch = runImport("SIRET;Date;Note\n73282932000074;12/11/2026;Premier échange\n", ImportTarget::Notes);
    $org = Organisation::query()->sole();
    expect($org->last_contact_at)->not->toBeNull();

    UndoImport::dispatch($batch->id);

    expect($org->refresh()->last_contact_at)->toBeNull();
});

it('brings an imported note dated in the future back to today, with a warning', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-13 11:00:00'));
    $org = Organisation::query()->create(['name' => 'Hôtel du Lac', 'siret' => '73282932000074']);

    $batch = runImport("SIRET;Date;Note\n73282932000074;15/03/2027;Rendez-vous prévu\n", ImportTarget::Notes);

    $note = Note::query()->sole();
    expect([$batch->created, $batch->errors])->toBe([1, 0])
        ->and($note->created_at->toDateTimeString())->toBe('2026-11-13 11:00:00')
        ->and($org->refresh()->last_contact_at?->toDateTimeString())->toBe('2026-11-13 11:00:00')
        ->and(rowMessages($batch, 2))->toContain("Date future ramenée à aujourd'hui");

    // Importing the same file again does not duplicate the note.
    $this->travel(1)->hours();
    $again = runImport("SIRET;Date;Note\n73282932000074;15/03/2027;Rendez-vous prévu\n", ImportTarget::Notes);
    expect(Note::query()->count())->toBe(1)->and($again->created)->toBe(0);
});

it('undoes only a finished import, and only once', function () {
    $batch = uploadImport("Raison sociale\nGarage Martin\n", ImportTarget::Organisations);
    simulateImport($batch);

    UndoImport::dispatch($batch->id);
    expect($batch->refresh()->status)->toBe(ImportBatch::SIMULATED)
        ->and($batch->canUndo())->toBeFalse();

    $batch = runImport("Raison sociale\nCafé des Arts\n", ImportTarget::Organisations);
    UndoImport::dispatch($batch->id);
    UndoImport::dispatch($batch->id);

    expect($batch->refresh()->status)->toBe(ImportBatch::UNDONE)
        ->and(AuditLog::query()->where('event', 'crm.import_undone')->count())->toBe(1);
});

it('re-imports a file after its import was undone', function () {
    $file = "Identifiant;Raison sociale\nC1;Garage Martin\nC2;Café des Arts\n";
    $first = runImport($file, ImportTarget::Organisations, ['source_system' => 'formevol']);
    UndoImport::dispatch($first->id);

    $again = runImport($file, ImportTarget::Organisations, ['source_system' => 'formevol']);

    expect([$again->updated, $again->errors])->toBe([2, 0])
        ->and(Organisation::query()->count())->toBe(2)
        ->and(rowMessages($again, 2))->toContain('Fiche restaurée depuis la corbeille.');
});

it('purges uploaded files and raw values after 30 days', function () {
    $old = runImport("Raison sociale\nGarage Martin\n", ImportTarget::Organisations);
    $old->forceFill(['created_at' => now()->subDays(31)])->save();
    $recent = runImport("Raison sociale\nCafé des Arts\n", ImportTarget::Organisations);
    $oldPath = (string) $old->stored_path;

    Artisan::call('tms:crm:purge-imports');

    expect(Storage::disk('local')->exists($oldPath))->toBeFalse()
        ->and($old->refresh()->stored_path)->toBeNull()
        ->and(DB::table('import_rows')->where('batch_id', $old->id)->value('source'))->toBeNull()
        // The outcome, the report and the undo stay possible.
        ->and($old->rows()->value('status'))->toBe(ImportRow::CREATED)
        ->and(Storage::disk('local')->exists((string) $old->report_path))->toBeTrue()
        ->and($old->canUndo())->toBeTrue()
        ->and(Storage::disk('local')->exists((string) $recent->stored_path))->toBeTrue()
        ->and($recent->stored_path)->toStartWith(TenantStorage::path('imports'));
});

it('never writes the uploaded file name in any import journal line', function () {
    $batch = uploadImport("Raison sociale\nGarage Martin\n", ImportTarget::Organisations, name: 'Export Jean Dupont.csv');
    simulateImport($batch);
    RunImport::dispatch($batch->id);
    UndoImport::dispatch($batch->id, $this->user->id);
    // A stuck run marked failed by a user, then one resumed and failed by the watchdog.
    foreach ([[], ['resumes' => 1], []] as $i => $options) {
        $stuck = uploadImport("Raison sociale\nCafé\n", ImportTarget::Organisations, name: "Liste Jean Dupont {$i}.csv");
        DB::table('import_batches')->where('id', $stuck->id)->update(['status' => ImportBatch::RUNNING, 'updated_at' => now()->subMinutes(20), 'options' => json_encode($options)]);
        if ($i === 0) {
            $stuck->refresh()->markFailed($this->user);
        }
    }
    app(ImportWatchdog::class)->run();

    $events = AuditLog::query()->where('event', 'like', 'crm.import%')->pluck('event')->unique()->sort()->values()->all();
    expect($events)->toBe(['crm.import_failed_marked', 'crm.import_resumed', 'crm.import_run', 'crm.import_undone'])
        ->and(AuditLog::query()->get()->toJson())->not->toContain('Dupont');
});

it('replaces the name of the uploaded file at the 30-day purge, which may name a person', function () {
    $old = uploadImport("Raison sociale\nGarage Martin\n", ImportTarget::Organisations, name: 'Export Jean Dupont.CSV');
    $old->forceFill(['created_at' => now()->subDays(31)])->save();
    $xlsx = uploadImport('contacts.xlsx', ImportTarget::People);
    $xlsx->forceFill(['created_at' => now()->subDays(31)])->save();
    $recent = uploadImport("Raison sociale\nCafé des Arts\n", ImportTarget::Organisations, name: 'Liste Marie Curie.csv');

    $lookalike = uploadImport("Raison sociale\nCafé\n", ImportTarget::Organisations, name: 'fichier-import Jean Dupont.csv');
    // Its file already purged: only its name still names a person.
    $lookalike->forceFill(['created_at' => now()->subDays(31)])->save();
    Storage::disk('local')->delete((string) $lookalike->stored_path);
    DB::table('import_batches')->where('id', $lookalike->id)->update(['stored_path' => null]);

    Artisan::call('tms:crm:purge-imports');
    Artisan::call('tms:crm:purge-imports'); // idempotent

    expect($old->refresh()->original_name)->toBe('fichier-import.csv')
        ->and($xlsx->refresh()->original_name)->toBe('fichier-import.xlsx')
        ->and($recent->refresh()->original_name)->toBe('Liste Marie Curie.csv')
        ->and($lookalike->refresh()->original_name)->toBe('fichier-import.csv')
        // The change is journaled without the former name.
        ->and(AuditLog::query()->where('auditable_id', $old->id)->get()->toJson())->not->toContain('Dupont');
});

// --- Fix round 1: undo never removes what users built on -------------------

it('keeps an imported fiche that received a note after the import', function () {
    $batch = runImport("Raison sociale\nGarage Martin\nCafé des Arts\n", ImportTarget::Organisations);
    $garage = Organisation::query()->where('name', 'Garage Martin')->sole();
    $note = new Note(['body' => 'Appel de suivi']);
    $note->notable()->associate($garage);
    $note->save();

    UndoImport::dispatch($batch->id);

    expect(Organisation::query()->pluck('name')->all())->toBe(['Garage Martin'])
        ->and($note->refresh()->trashed())->toBeFalse()
        ->and(rowMessages($batch, 2))->toBe([UndoImport::KEPT_LINKED]);
});

it('keeps an imported fiche given a link by a user, and the link survives', function () {
    $batch = runImport('contacts.xlsx', ImportTarget::Affiliations);
    $elodie = Person::query()->where('email', 'elodie.durand@bellevue.fr')->sole();
    $other = Organisation::query()->create(['name' => 'Autre employeur']);
    $userLink = affiliate($elodie, $other, ['job_title' => 'Consultante']);

    UndoImport::dispatch($batch->id);

    expect(Person::query()->pluck('id')->all())->toBe([$elodie->id])
        ->and($userLink->refresh()->trashed())->toBeFalse()
        // The link the import created (to Hôtel Bellevue) is undone.
        ->and(Affiliation::query()->pluck('id')->all())->toBe([$userLink->id])
        ->and(Organisation::query()->pluck('name')->all())->toBe(['Autre employeur']);
});

it('keeps a fiche edited by a user while the import was running', function () {
    $this->travelTo(now()->setDate(2026, 11, 13)->setTime(10, 0));
    $batch = runImport("Raison sociale\nGarage Martin\nCafé des Arts\n", ImportTarget::Organisations);
    // A long run: it ended at 10:00:10; the user saved the fiche at 10:00:05.
    $batch->forceFill(['finished_at' => now()->addSeconds(10)])->save();
    $garage = Organisation::query()->where('name', 'Garage Martin')->sole();
    $garage->update(['city' => 'Pau']);
    DB::table('organisations')->where('id', $garage->id)->update(['updated_at' => now()->addSeconds(5)]);
    $this->travel(1)->minutes();

    UndoImport::dispatch($batch->id);

    expect(Organisation::query()->pluck('name')->all())->toBe(['Garage Martin'])
        ->and(rowMessages($batch, 2))->toBe([UndoImport::KEPT_MODIFIED]);
});

it('keeps a fiche that a later import linked to', function () {
    $first = runImport("Raison sociale;SIRET;Ville\nHôtel Bellevue;73282932000074;Annecy\n", ImportTarget::Organisations);
    $second = runImport('contacts.xlsx', ImportTarget::Affiliations);
    $bellevue = Organisation::query()->where('siret', '73282932000074')->sole();
    expect($bellevue->affiliations()->count())->toBe(2);

    UndoImport::dispatch($first->id);

    expect($bellevue->refresh()->trashed())->toBeFalse()
        ->and($bellevue->affiliations()->count())->toBe(2)
        ->and(rowMessages($first, 2))->toBe([UndoImport::KEPT_LINKED])
        ->and($second->refresh()->status)->toBe(ImportBatch::DONE);
});

it('removes a fiche created then completed by the same import', function () {
    $batch = runImport("Identifiant;Raison sociale;Ville\nC1;Garage Martin;\nC1;Garage Martin;Pau\n", ImportTarget::Organisations, ['source_system' => 'formevol']);
    expect([$batch->created, $batch->updated])->toBe([1, 1]);
    $this->travel(1)->minutes();

    UndoImport::dispatch($batch->id);

    expect(Organisation::query()->count())->toBe(0);
});

it('keeps a person whose consent was recorded since the import', function () {
    $batch = runImport("Nom;Prénom;E-mail\nMartin;Jeanne;jeanne@exemple.test\nDurand;Paul;paul@exemple.test\n", ImportTarget::People);
    expect($batch->created)->toBe(2);
    $jeanne = Person::query()->where('last_name', 'Martin')->sole();
    Consent::query()->create(['person_id' => $jeanne->id, 'channel' => 'email', 'granted' => true, 'source' => 'Formulaire']);

    $this->travel(1)->minutes();
    UndoImport::dispatch($batch->id);

    expect(Person::query()->pluck('last_name')->all())->toBe(['Martin'])
        ->and(rowMessages($batch, 2))->toBe([UndoImport::KEPT_LINKED]);
});

it('purges the files of stuck batches but never of a batch still progressing', function () {
    $make = function (string $status, int $idleMinutes) {
        $batch = uploadImport("Raison sociale;Origine\nGarage Martin;Salon de Jeanne Dupont\n", ImportTarget::Organisations);
        simulateImport($batch);
        $batch->refresh();
        DB::table('import_batches')->where('id', $batch->id)->update([
            'status' => $status, 'created_at' => now()->subDays(31), 'updated_at' => now()->subMinutes($idleMinutes),
        ]);

        return $batch;
    };
    $stuckRun = $make(ImportBatch::RUNNING, ImportBatch::STUCK_MINUTES + 5);
    $stuckSimulation = $make(ImportBatch::SIMULATING, ImportBatch::STUCK_MINUTES + 5);
    $activeRun = $make(ImportBatch::RUNNING, 1);
    $activeSimulation = $make(ImportBatch::SIMULATING, 1);
    $activeUndo = $make(ImportBatch::UNDOING, 1);
    expect($stuckRun->simulation['unknown_values'] ?? [])->not->toBe([]);

    Artisan::call('tms:crm:purge-imports');

    foreach ([$stuckRun, $stuckSimulation] as $batch) {
        $batch->refresh();
        expect($batch->stored_path)->toBeNull()
            ->and(json_encode($batch->simulation))->not->toContain('Jeanne Dupont');
    }
    foreach ([$activeRun, $activeSimulation, $activeUndo] as $batch) {
        expect($batch->refresh()->stored_path)->not->toBeNull();
    }
});
