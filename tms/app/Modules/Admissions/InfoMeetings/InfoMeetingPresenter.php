<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Permissions;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Props of the information meeting screens.
 */
final class InfoMeetingPresenter
{
    /**
     * @param  LengthAwarePaginator<int, InfoMeeting>  $page
     * @return array<string, mixed>
     */
    public static function page(LengthAwarePaginator $page): array
    {
        /** @var list<InfoMeeting> $items */
        $items = $page->items();
        $counts = self::counts(array_map(fn (InfoMeeting $m) => $m->id, $items));
        $labels = self::labels(array_merge(array_map(fn (InfoMeeting $m) => $m->das_id, $items)));
        $users = User::query()->whereIn('id', array_filter(array_map(fn (InfoMeeting $m) => $m->responsible_user_id, $items)))->pluck('name', 'id');

        return [
            'data' => array_map(fn (InfoMeeting $m) => [
                ...self::summary($m),
                'das' => $labels[$m->das_id] ?? null,
                'responsible' => $m->responsible_user_id !== null ? ($users[$m->responsible_user_id] ?? null) : null,
                'counts' => $counts[$m->id] ?? self::emptyCounts(),
            ], $items),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function show(InfoMeeting $meeting, User $user): array
    {
        $trainings = self::trainings($meeting->trainingIds());
        $labels = self::labels(array_filter([$meeting->das_id, $meeting->origin_id]));

        return [
            'meeting' => [
                ...self::summary($meeting),
                'das' => $labels[$meeting->das_id] ?? null,
                'origin' => $meeting->origin_id !== null ? ($labels[$meeting->origin_id] ?? null) : null,
                'responsible' => $meeting->responsible_user_id !== null ? User::query()->whereKey($meeting->responsible_user_id)->value('name') : null,
                'trainings' => $trainings,
                'trashed' => $meeting->trashed(),
            ],
            'counts' => self::counts([$meeting->id])[$meeting->id] ?? self::emptyCounts(),
            'link' => self::link($meeting),
            'is_today' => $meeting->day() === now('Europe/Paris')->format('Y-m-d'),
            'can' => [
                'update' => ! $meeting->trashed() && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::CANDIDATURES_UPDATE, $meeting),
                'delete' => ! $meeting->trashed() && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::CANDIDATURES_DELETE, $meeting),
            ],
        ];
    }

    /**
     * The open link of today, with its QR code.
     *
     * @return array{url: string, svg: string}|null
     */
    public static function link(InfoMeeting $meeting): ?array
    {
        $token = InfoMeetingLink::current($meeting);
        if ($token === null) {
            return null;
        }
        $url = InfoMeetingLink::url($token);

        return ['url' => $url, 'svg' => InfoMeetingQr::svg($url)];
    }

    /**
     * @return array<string, mixed>
     */
    public static function form(InfoMeeting $meeting): array
    {
        $paris = fn ($at) => $at->setTimezone('Europe/Paris')->format('Y-m-d H:i');

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'starts_at' => $paris($meeting->starts_at),
            'ends_at' => $paris($meeting->ends_at),
            'location' => $meeting->location,
            'das_id' => $meeting->das_id,
            'origin_id' => $meeting->origin_id,
            'responsible_user_id' => $meeting->responsible_user_id,
            'training_ids' => $meeting->trainingIds(),
            'das_locked' => $meeting->entries()->where('status', InfoMeetingEntry::VALIDATED)->exists(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        $items = fn (ReferenceList $list) => ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();

        return [
            'das' => $items(ReferenceList::Das),
            'origins' => $items(ReferenceList::ContactOrigin),
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->values()->all(),
            'training_options' => array_map(fn (TrainingData $t) => ['value' => $t->id, 'label' => $t->title, 'das_id' => $t->das_id], app(Trainings::class)->options()),
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, title: string, active: bool}>
     */
    public static function trainings(array $ids): array
    {
        $found = [];
        foreach (app(Trainings::class)->findMany($ids) as $training) {
            $found[$training->id] = $training;
        }

        return array_values(array_filter(array_map(fn (string $id) => isset($found[$id]) ? ['id' => $id, 'title' => $found[$id]->title, 'active' => $found[$id]->is_active] : null, $ids)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(InfoMeeting $meeting): array
    {
        $start = $meeting->starts_at->setTimezone('Europe/Paris');

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'day' => $start->format('Y-m-d'),
            'starts' => $start->format('H:i'),
            'ends' => $meeting->ends_at->setTimezone('Europe/Paris')->format('H:i'),
            'location' => $meeting->location,
        ];
    }

    /**
     * @param  list<string>  $meetingIds
     * @return array<string, array{pending: int, validated: int, discarded: int}>
     */
    public static function counts(array $meetingIds): array
    {
        $counts = [];
        if ($meetingIds === []) {
            return $counts;
        }
        $rows = DB::table('info_meeting_entries')->whereIn('info_meeting_id', $meetingIds)
            ->selectRaw('info_meeting_id, status, count(*) as n')->groupBy('info_meeting_id', 'status')->get();
        foreach ($rows as $row) {
            $counts[$row->info_meeting_id] ??= self::emptyCounts();
            $counts[$row->info_meeting_id][$row->status] = (int) $row->n;
        }

        return $counts;
    }

    /** @return array{pending: int, validated: int, discarded: int} */
    private static function emptyCounts(): array
    {
        return ['pending' => 0, 'validated' => 0, 'discarded' => 0];
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, string>
     */
    private static function labels(array $ids): array
    {
        /** @var array<string, string> */
        return ReferenceItem::query()->whereIn('id', array_values(array_unique($ids)))->pluck('label', 'id')->all();
    }
}
