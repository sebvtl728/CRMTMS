<?php

use App\Modules\Marches\Region\RegionLineCheck;

/** A complete line of the Région import (columns 1 to 58), outside AGORA. */
function rgCompleteLine(array $changes = []): array
{
    $line = array_fill(1, 58, '');
    $values = [
        1 => 'CV-2026-12', 2 => 'AC-2026-114', 5 => '2', 6 => 'Martin', 7 => 'Durand', 8 => 'Léa', 9 => '1990-04-12', 10 => '1',
        11 => '3', 13 => '28', 14 => 'des Lilas', 17 => '44000', 18 => 'NANTES', 20 => '44109', 21 => '0611223344', 23 => 'lea@example.test',
        25 => '1', 26 => '00', 28 => '3', 29 => '4', 30 => 'O', 31 => '2026-01-05', 35 => 'O', 36 => 'N', 37 => 'N', 38 => 'N',
        39 => '2', 40 => 'N', 41 => '4', 42 => '2', 44 => '12', 45 => '4', 48 => '5', 53 => '1', 56 => '250', 57 => '44109', 58 => '1',
    ];
    foreach (array_replace($values, $changes) as $col => $value) {
        $line[$col] = $value;
    }

    return $line;
}

function rgContext(array $changes = []): array
{
    return ['agora' => false, 'remuneration_open' => false, 'action_starts_on' => '2026-09-01', 'commune_known' => true, ...$changes];
}

function rgCheck(array $changes = [], array $context = []): array
{
    return RegionLineCheck::check(rgCompleteLine($changes), rgContext($context));
}

function rgColumns(array $errors): array
{
    return array_column($errors, 'column');
}

it('accepts a complete line', function () {
    expect(rgCheck())->toBe([]);
});

it('reports a missing civility with the Région code', function () {
    expect(rgCheck([5 => '']))->toBe([['column' => 5, 'code' => '201', 'message' => 'Aucune valeur renseignée pour le champ Civilité.']]);
});

it('reports a missing postal code', function () {
    expect(rgCheck([17 => '']))->toContain(['column' => 17, 'code' => '307', 'message' => 'Aucune valeur renseignée pour le champ Code postal.']);
});

it('reports an unknown commune', function () {
    expect(rgCheck(context: ['commune_known' => false]))
        ->toBe([['column' => 20, 'code' => '314', 'message' => 'Le code INSEE ne correspond pas au code postal et à la ville.']]);
});

it('checks the NIR of an AGORA action without quoting it', function () {
    $errors = rgCheck([3 => '1850578006084', 4 => '90'], ['agora' => true]);

    expect($errors)->toBe([['column' => 3, 'code' => null, 'message' => 'Le NIR et sa clé ne sont pas valides.']])
        ->and(json_encode($errors))->not->toContain('1850578006084')
        ->and(rgCheck([3 => '1850578006084', 4 => '91'], ['agora' => true]))->toBe([])
        ->and(rgColumns(rgCheck(context: ['agora' => true])))->toBe([3])
        ->and(rgCheck())->toBe([]);
});

it('requires the birth name for a woman or an AGORA action', function () {
    expect(rgColumns(rgCheck([7 => ''])))->toBe([7])
        ->and(rgCheck([7 => '', 5 => '1']))->toBe([]);
});

it('checks names, age, phone and email', function () {
    expect(rgCheck([6 => 'Dupont2'])[0]['code'])->toBe('204')
        ->and(rgCheck([9 => '2012-01-10']))->toBe([['column' => 9, 'code' => '214', 'message' => 'Stagiaire trop jeune : 15 ans au moins au début de l\'action.']])
        ->and(rgCheck([9 => '1920-01-10'])[0]['code'])->toBe('215')
        ->and(rgCheck([9 => '12/04/1990'])[0]['code'])->toBe('213')
        ->and(rgCheck([21 => '06123'])[0]['code'])->toBe('315')
        ->and(rgCheck([21 => '06 11 22 33 44']))->toBe([])
        ->and(rgCheck([23 => 'lea@'])[0]['code'])->toBe('317');
});

it('checks the prescriber columns', function () {
    expect(rgCheck([26 => '4A'])[0]['code'])->toBe('322')
        ->and(rgCheck([25 => '3', 26 => '44'])[0]['code'])->toBe('323')
        ->and(rgCheck([25 => '3', 26 => '44', 27 => '120']))->toBe([])
        ->and(rgCheck([25 => '1', 26 => '00']))->toBe([]);
});

it('checks the remuneration', function () {
    expect(rgColumns(rgCheck(context: ['remuneration_open' => true])))->toBe([54])
        ->and(rgColumns(rgCheck([54 => 'O'], ['remuneration_open' => true])))->toBe([55])
        ->and(rgCheck([54 => 'O', 55 => '2'], ['remuneration_open' => true]))->toBe([]);
});

it('reports a value without Région key', function () {
    expect(rgCheck([29 => '?']))->toBe([['column' => 29, 'code' => '327', 'message' => 'La valeur du champ Situation professionnelle ne correspond pas à une valeur du référentiel.']]);
});

it('asks for the action number of the session', function () {
    expect(rgCheck([2 => '']))->toBe([['column' => 2, 'code' => '103', 'message' => 'Rattachez la session au lot et saisissez son n° d\'action Région.']]);
});

it('checks the format of the columns added after the notice', function () {
    expect(rgColumns(rgCheck([56 => '25'])))->toBe([56])
        ->and(rgColumns(rgCheck([57 => '4410'])))->toBe([57])
        ->and(rgCheck([57 => '2A004']))->toBe([])
        ->and(rgCheck([56 => '', 57 => '', 58 => '']))->toBe([]);
});

it('accepts the Corsican INSEE codes and departments 2A and 2B', function () {
    expect(rgCheck([17 => '20000', 18 => 'AJACCIO', 20 => '2A004', 57 => '2B033', 25 => '3', 26 => '2A', 27 => 'P1']))->toBe([])
        ->and(rgColumns(rgCheck([20 => '2C004'])))->toContain(20)
        ->and(rgColumns(rgCheck([25 => '3', 26 => '2C', 27 => 'P1'])))->toContain(26);
});

it('asks for the Région code of the prescribing organisation when its columns are empty', function () {
    $messages = array_column(rgCheck([25 => '', 26 => '']), 'message');

    expect($messages)->toContain('Aucune valeur renseignée pour le champ Type de prescripteur : renseignez le code prescripteur Région de l\'organisation qui a prescrit.')
        ->and(implode(' ', $messages))->not->toContain('indiquez « Aucun »');
});
