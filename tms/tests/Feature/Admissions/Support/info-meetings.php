<?php

/*
 * Helpers of the info meeting tests (require_once, after admissions.php).
 */

use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Catalogue\Training;
use App\Modules\Core\References\ReferenceList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A meeting of the DAS « Hôtellerie-restauration » with $trainings (default:
 * CAP Cuisine and CAP Pâtisserie), stored directly (no writer).
 *
 * @param  list<Training>|null  $trainings
 * @param  array<string, mixed>  $attributes
 */
function imMeeting(?array $trainings = null, array $attributes = []): InfoMeeting
{
    $trainings ??= [adTraining(), adTraining('CAP Pâtisserie', 'RNCP36005')];
    $start = CarbonImmutable::now('Europe/Paris')->setTime(14, 0);
    $meeting = InfoMeeting::query()->create([
        'title' => 'Info collective Hôtellerie',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'starts_at' => $start,
        'ends_at' => $start->addHours(2),
        'location' => 'Salle 2',
        ...$attributes,
    ]);
    foreach ($trainings as $training) {
        DB::table('info_meeting_trainings')->insert(['tenant_id' => tenant()->id, 'info_meeting_id' => $meeting->id, 'training_id' => $training->id]);
    }

    return $meeting->refresh();
}
