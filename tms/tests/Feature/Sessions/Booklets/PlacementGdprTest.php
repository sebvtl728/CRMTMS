<?php

use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Gdpr\Anonymiser;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Gdpr\FicheReferences;
use App\Modules\Sessions\Gdpr\PersonSessionsExport;
use App\Modules\Sessions\Planning\PlacementPeriodHost;
use App\Modules\Sessions\Planning\PlacementPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';

beforeEach(function () {
    plSetUp();
    Queue::fake();
    Storage::fake('local');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-25 14:00', 'Europe/Paris'));

    $session = plSession('2026-09-01', '2026-09-30');
    $this->dossier = l2Dossier();
    $this->trainee = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea.durand@example.test']);
    $enrolment = l2Enrol($this->dossier, $session, $this->trainee);
    $this->period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage en salle']);
    $this->tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']);
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    PlacementPeriods::setHost($this->period, $enrolment, ['organisation_id' => $host->id, 'tutor_person_id' => $this->tutor->id]);
    $this->page = PlacementPages::page($this->period->id, $this->dossier->id, $this->trainee->id);

    // The trainee signed by her link, the tutor's link left open.
    $links = app(FollowUpLinks::class);
    $traineeLink = $links->send($this->page, 'trainee', null);
    $this->traineeDrawing = TenantStorage::path('booklet_signatures', $traineeLink->id.'.png');
    Storage::disk(TenantStorage::DISK)->put($this->traineeDrawing, 'png-bytes');
    $this->page->forceFill([
        'entries' => ['missions' => 'Service en salle'], 'observations' => ['appreciation' => 'Très impliquée'],
        'trainee_signed_at' => now(), 'trainee_signature_path' => $this->traineeDrawing, 'trainee_signer_name' => 'Léa DURAND',
        'trainee_ip' => '10.0.0.1', 'trainee_agent' => 'Firefox', 'trainee_link_id' => $traineeLink->id,
    ])->save();
    FollowUpLinks::close($this->page, 'trainee');
    $this->tutorToken = null;
    $this->tutorLink = $links->send($this->page->refresh(), 'tutor', null);
    Queue::assertPushed(SendFollowUpLink::class, function (SendFollowUpLink $job) {
        if ($job->linkId === $this->tutorLink->id) {
            $this->tutorToken = $job->token;
        }

        return true;
    });
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('wipes the trainee\'s activities, signatures and the addresses of the links of her pages, and closes them', function () {
    app(Anonymiser::class)->anonymise($this->trainee, 'manual');

    $page = $this->page->fresh();
    expect($page->entries)->toBeNull()->and($page->observations)->toBeNull()
        ->and($page->trainee_signer_name)->toBeNull()->and($page->trainee_ip)->toBeNull()->and($page->trainee_agent)->toBeNull()
        ->and($page->trainee_signature_path)->toBeNull()->and($page->trainee_signed_at)->not->toBeNull();
    Storage::disk(TenantStorage::DISK)->assertMissing($this->traineeDrawing);
    foreach (FollowUpLink::query()->where('follow_up_page_id', $this->page->id)->get() as $link) {
        expect($link->email)->toBeNull()->and($link->signer_name)->toBeNull()->and($link->closed_at)->not->toBeNull();
    }
    expect(FollowUpLinks::find((string) $this->tutorToken))->toBeNull();
});

it('wipes the address, the name and the signature of an anonymised tutor, the trainee\'s page kept', function () {
    $this->page->forceFill(['tutor_signed_at' => now(), 'tutor_signer_name' => 'Paul MARTIN', 'tutor_ip' => '10.0.0.2',
        'tutor_agent' => 'Safari', 'tutor_link_id' => $this->tutorLink->id])->save();

    app(Anonymiser::class)->anonymise($this->tutor, 'manual');

    $page = $this->page->fresh();
    $link = $this->tutorLink->fresh();
    expect($link->email)->toBeNull()->and($link->signer_name)->toBeNull()->and($link->closed_at)->not->toBeNull()
        ->and($page->tutor_signer_name)->toBeNull()->and($page->tutor_ip)->toBeNull()->and($page->tutor_agent)->toBeNull()
        ->and($page->tutor_signed_at)->not->toBeNull()
        ->and($page->entries)->toBe(['missions' => 'Service en salle'])
        ->and($page->trainee_signer_name)->toBe('Léa DURAND');
});

it('repoints the tutor and his links on a merge, his link still opening', function () {
    $keep = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin-Durand', 'email' => 'paul@example.test']);

    FicheReferences::merge('person', $keep->id, $this->tutor->id);

    expect(PlacementPeriodHost::query()->sole()->tutor_person_id)->toBe($keep->id)
        ->and($this->tutorLink->fresh()->person_id)->toBe($keep->id)
        ->and(FollowUpLinks::find((string) $this->tutorToken)?->id)->toBe($this->tutorLink->id)
        ->and(FicheReferences::linked('person', $keep->id))->toBeTrue();
});

it('exports the placement pages and the links of a person', function () {
    $export = PersonSessionsExport::for($this->trainee->id);

    expect($export['livrets'])->toHaveCount(1)
        ->and($export['livrets'][0]['partie'])->toBe('stage')
        ->and($export['livrets'][0]['stage'])->toBe('Stage en salle')
        ->and($export['livrets'][0]['travaux_stagiaire'])->toBe(['missions' => 'Service en salle'])
        ->and($export['liens_livrets'])->toHaveCount(1)
        ->and($export['liens_livrets'][0]['email'])->toBe('lea.durand@example.test')
        ->and($export['liens_livrets'][0]['signataire'])->toBe('stagiaire')
        ->and(PersonSessionsExport::for($this->tutor->id)['liens_livrets'][0]['signataire'])->toBe('tuteur');
});
