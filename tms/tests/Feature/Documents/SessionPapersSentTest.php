<?php

use App\Modules\Sessions\Public\SentPapers;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/documents.php';

beforeEach(function () {
    fakeImportDisk();
    plSetUp();
    docGotenberg();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-19 10:00', 'Europe/Paris'));
});

it('counts the papers sent with the dates of the session, not those only issued', function () {
    $x = docFinishedSession();
    $id = $x['session']->id;
    $this->actingAs(admin(twoFactor: true))->from("/sessions/$id");

    $this->post("/sessions/$id/documents", ['type' => 'convocation'])->assertSessionHasNoErrors();
    expect(SentPapers::of($id))->toBe([]);

    // Only Léa has an e-mail.
    $this->post("/sessions/$id/documents/send", ['type' => 'convocation'])->assertSessionHasNoErrors();
    expect(SentPapers::of($id))->toBe(['Convocation (1)']);

    $other = TrainingSession::query()->findOrFail(l2Session()->id);
    expect(SentPapers::of($other->id))->toBe([]);
});
