<?php

use App\Modules\Sessions\Planning\Conflict;
use App\Modules\Sessions\Planning\Conflicts;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 08:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('keeps up to three alerts word for word', function () {
    $alerts = [
        new Conflict('holiday', 'Le 14/07/2026 est férié (Fête nationale).', '2026-07-14'),
        new Conflict('trainer_busy', 'Léa Martin a déjà une séance le 15/07/2026 de 09:00 à 12:00 (S-2026-0004).', '2026-07-15', 'Léa Martin', 'S-2026-0004'),
    ];

    expect(Conflicts::summary($alerts))->toBe('Le 14/07/2026 est férié (Fête nationale). Léa Martin a déjà une séance le 15/07/2026 de 09:00 à 12:00 (S-2026-0004).')
        ->and(Conflicts::summary([]))->toBeNull();
});

it('condenses many alerts by kind, person and sessions', function () {
    $alerts = [];
    foreach (['2026-12-01', '2026-12-02', '2027-02-22'] as $day) {
        $alerts[] = new Conflict('trainer_busy', "x {$day}", $day, 'severine', 'S-2026-0004');
        $alerts[] = new Conflict('trainer_busy', "y {$day}", $day, 'severine', 'S-2026-0004');
    }
    $alerts[] = new Conflict('room_busy', 'z', '2026-12-03', 'Salle 10', 'S-2026-0007');
    $alerts[] = new Conflict('holiday', 'Le 25/12/2026 est férié (Noël).', '2026-12-25');

    expect(Conflicts::summary($alerts))->toBe(
        '8 alertes sur ces séances. severine a déjà une séance aux mêmes heures : 6 séances du 01/12/2026 au 22/02/2027 (S-2026-0004).'
        .' z'
        .' Le 25/12/2026 est férié (Noël).'
        .' Le détail est sur chaque séance du planning.'
    );
});

it('sends a condensed warning when a trainer busy elsewhere is given to many séances', function () {
    $trainer = plTrainer('Martin');
    $other = plModule(plSession('2026-09-01', '2026-09-30'));
    $session = plSession('2026-09-01', '2026-09-30');
    $module = plModule($session);
    $ids = [];
    foreach (['2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10', '2026-09-11'] as $day) {
        plSeance($other, $day, '09:00', '12:00', ['trainer_id' => $trainer->id]);
        $ids[] = plSeance($module, $day, '09:00', '12:00')->id;
    }

    $this->actingAs(plManager())->post("/sessions/{$session->id}/seances/batch", [
        'seance_ids' => $ids, 'apply_trainer' => true, 'trainer_id' => $trainer->id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(session('warning'))->toStartWith('5 alertes sur ces séances. ')
        ->toContain('a déjà une séance aux mêmes heures : 5 séances du 07/09/2026 au 11/09/2026 (S-')
        ->toEndWith('Le détail est sur chaque séance du planning.');
});
