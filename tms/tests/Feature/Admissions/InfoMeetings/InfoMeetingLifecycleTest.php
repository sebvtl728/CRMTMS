<?php

use App\Modules\Admissions\Gdpr\PurgeInfoMeetingEntries;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Duplicates\Merger;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../Support/info-meetings.php';

beforeEach(function () {
    adSetUp();
});

/** An entry of $meeting stored as is (status, typed data). */
function ilEntry(InfoMeeting $meeting, string $status = InfoMeetingEntry::PENDING, ?string $personId = null): InfoMeetingEntry
{
    $entry = $meeting->entries()->create([
        'source' => InfoMeetingEntry::PUBLIC, 'data' => ['first_name' => 'Léa', 'last_name' => 'Martin'],
        'consent_at' => now(), 'submitted_at' => now(),
    ]);
    $entry->forceFill(['status' => $status, 'person_id' => $personId])->save();

    return $entry;
}

function ilTodo($user): ?int
{
    return collect(TodoSources::for($user))->firstWhere('key', 'admissions.info_meeting_entries')['count'] ?? null;
}

it('counts the records to check within the DAS scope, trashed meetings left out', function () {
    $mine = imMeeting();
    ilEntry($mine);
    ilEntry($mine, InfoMeetingEntry::VALIDATED);
    $other = imMeeting(null, ['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id]);
    ilEntry($other);
    $trashed = imMeeting();
    ilEntry($trashed);
    $trashed->delete();

    expect(ilTodo(admin(twoFactor: true)))->toBe(2);

    $user = adUser([Permissions::INFO_MEETINGS_VIEW => AccessScope::Das, Permissions::INFO_MEETINGS_VALIDATE => AccessScope::Das]);
    followDas($user, ReferenceItem::query()->findOrFail($mine->das_id));
    expect(ilTodo($user))->toBe(1)
        ->and(ilTodo(adUser([Permissions::INFO_MEETINGS_VIEW => null])))->toBeNull();
});

it('purges the records not validated three months after the meeting', function () {
    $old = imMeeting(null, ['starts_at' => CarbonImmutable::now()->subMonths(4), 'ends_at' => CarbonImmutable::now()->subMonths(4)->addHour()]);
    $pending = ilEntry($old);
    $discarded = ilEntry($old, InfoMeetingEntry::DISCARDED);
    $validated = ilEntry($old, InfoMeetingEntry::VALIDATED);
    $recent = imMeeting(null, ['starts_at' => CarbonImmutable::now()->subMonths(2), 'ends_at' => CarbonImmutable::now()->subMonths(2)->addHour()]);
    $kept = ilEntry($recent);
    $trashedOld = imMeeting(null, ['starts_at' => CarbonImmutable::now()->subMonths(5), 'ends_at' => CarbonImmutable::now()->subMonths(5)->addHour()]);
    $inTrash = ilEntry($trashedOld);
    $trashedOld->delete();

    expect(app(PurgeInfoMeetingEntries::class)->run())->toBe(3)
        ->and(InfoMeetingEntry::query()->whereKey([$pending->id, $discarded->id, $inTrash->id])->exists())->toBeFalse()
        ->and(InfoMeetingEntry::query()->whereKey([$validated->id, $kept->id])->count())->toBe(2);
});

it('repoints the records when two people are merged', function () {
    $keep = makePerson('Martin', ['first_name' => 'Léa']);
    $drop = makePerson('Martin', ['first_name' => 'Lea']);
    $entry = ilEntry(imMeeting(), InfoMeetingEntry::VALIDATED, $drop->id);

    app(Merger::class)->people($keep, $drop, []);

    expect($entry->fresh()->person_id)->toBe($keep->id);
});

it('puts a meeting in the administrator trash and restores it', function () {
    $meeting = imMeeting();
    $meeting->delete();
    $admin = admin(twoFactor: true);

    $url = (TrashSources::get('admissions.info_meeting')->restore)($meeting->id, $admin);

    expect($url)->toBe(route('admissions.info-meetings.show', $meeting->id))
        ->and($meeting->fresh()->trashed())->toBeFalse();
});

it('declares a guide section for the info meetings', function () {
    expect(collect(UserGuide::sections())->firstWhere('key', 'admissions.info_meetings'))->not->toBeNull();
});
