<?php

use App\Modules\Admissions\InfoMeetings\IdScan\ZoneOcr;
use Carbon\CarbonImmutable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

it('describes the lines read with only the document code of the first line in clear', function () {
    expect(ZoneOcr::describe(['IDFRAX4RTBPFW46<<<<<<<<<<<<<<<', '7408122F1204159FRA<<<<<<<<<<<6', 'ERIKSSON<<ANNA<MARIA<<<<<<<<<<']))
        ->toBe(['IDFRAA9AAAAAA99<<<<<<<<<<<<<<< (30)', '9999999A9999999AAA<<<<<<<<<<<9 (30)', 'AAAAAAAA<<AAAA<AAAAA<<<<<<<<<< (30)']);
});

it('reduces a large photo smoothly: fine print averages out instead of breaking into jagged pixels', function () {
    // 1-pixel black and white stripes: a smooth reduction gives grey, a crude one black or white.
    $image = imagecreatetruecolor(6000, 1200);
    for ($x = 0; $x < 6000; $x++) {
        imageline($image, $x, 0, $x, 1199, $x % 2 === 0 ? 0x000000 : 0xFFFFFF);
    }
    ob_start();
    imagepng($image);
    $photo = (string) ob_get_clean();
    Process::fake(['*' => Process::result(output: '')]);

    (new ZoneOcr)->read($photo, CarbonImmutable::parse('2026-12-09'));

    $read = null;
    Process::assertRan(function (PendingProcess $p) use (&$read) {
        $read ??= is_string($p->input) ? imagecreatefromstring($p->input) : null;

        return true;
    });
    expect($read)->not->toBeNull()->and(imagesx($read))->toBeLessThanOrEqual(2000);
    $greys = [];
    foreach ([10, 333, 777, 1500] as $x) {
        $greys[] = imagecolorat($read, $x, 20) & 0xFF;
    }
    foreach ($greys as $grey) {
        expect($grey)->toBeGreaterThan(40)->toBeLessThan(215);
    }
});
