<?php

use App\Modules\Core\Trash\TrashCursor;
use Carbon\CarbonImmutable;

it('round-trips a cursor with its microseconds', function () {
    $at = CarbonImmutable::parse('2026-12-05 14:02:03.123456', 'Europe/Paris');
    $id = '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    $decoded = TrashCursor::decode(TrashCursor::encode($at, 'crm.note', $id));

    expect($decoded)->not->toBeNull()
        ->and($decoded['at']->format('Y-m-d H:i:s.u'))->toBe($at->utc()->format('Y-m-d H:i:s.u'))
        ->and($decoded['key'])->toBe('crm.note')
        ->and($decoded['id'])->toBe($id);
});

it('ignores a malformed cursor', function (?string $raw) {
    expect(TrashCursor::decode($raw))->toBeNull();
})->with([null, '', 'garbage', 'eyJhdCI6MX0', str_repeat('a', 600)]);
