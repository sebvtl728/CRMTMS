<?php

use App\Modules\Admissions\AdmissionsServiceProvider;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
    AdmissionsServiceProvider::registerTrainingUsage();
});

it('stores an encrypted entry and lists the meeting trainings in order', function () {
    $cuisine = adTraining();
    $patisserie = adTraining('CAP Pâtisserie', 'RNCP36005');
    $meeting = imMeeting([$patisserie, $cuisine]);

    $entry = $meeting->entries()->create([
        'status' => InfoMeetingEntry::PENDING,
        'source' => InfoMeetingEntry::PUBLIC,
        'data' => ['last_name' => 'Durand'],
        'consent_at' => now(),
        'submitted_at' => now(),
    ]);

    expect(DB::table('info_meeting_entries')->value('data'))->not->toContain('Durand')
        ->and($entry->fresh()->data['last_name'])->toBe('Durand')
        ->and($entry->fresh()->candidature_ids)->toBe([])
        ->and($meeting->trainingIds())->toBe([$patisserie->id, $cuisine->id])
        ->and($meeting->day())->toBe(now('Europe/Paris')->format('Y-m-d'));
});

it('declares the DAS, the origin and the trainings it uses', function () {
    $training = adTraining();
    $origin = crmItem(ReferenceList::ContactOrigin, 'Salon');
    $meeting = imMeeting([$training], ['origin_id' => $origin->id]);

    expect(ReferenceUsage::isInUse(crmItem(ReferenceList::Das, 'Hôtellerie-restauration')))->toBeTrue()
        ->and(ReferenceUsage::isInUse($origin))->toBeTrue()
        ->and(TrainingUsage::isUsed($training->id))->toBeTrue();

    expect($meeting)->not->toBeNull();
});
