<?php

/*
 * Helpers of the info meeting tests (require_once, after admissions.php).
 */

use App\Modules\Admissions\InfoMeetings\EntryForm;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntries;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Catalogue\Training;
use App\Modules\Core\References\ReferenceItem;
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

function irSituation(): ReferenceItem
{
    return ReferenceItem::query()->where('list', ReferenceList::ProfessionalSituation->value)->where('is_active', true)->orderBy('position')->firstOrFail();
}

/** A pending public entry of $meeting typed with $overrides. */
function irEntry(InfoMeeting $meeting, array $overrides = []): InfoMeetingEntry
{
    $clean = EntryForm::validate($meeting, [
        'first_name' => 'Léa', 'last_name' => 'Martin', 'birth_date' => '2001-04-03', 'mobile' => '0611223344',
        'email' => 'lea.martin@example.test', 'address_line1' => '3 rue des Lilas', 'postal_code' => '69001', 'city' => 'Lyon',
        'professional_situation_id' => irSituation()->id,
        'education_level_id' => crmItem(ReferenceList::EducationLevel, 'Niveau 4 (baccalauréat)')->id,
        'last_diploma' => 'Bac pro', 'france_travail_id' => '1234567A',
        'training_ids' => $meeting->trainingIds(), 'consent' => true,
        ...$overrides,
    ]);

    return app(InfoMeetingEntries::class)->submit($meeting, $clean, InfoMeetingEntry::PUBLIC, null);
}
