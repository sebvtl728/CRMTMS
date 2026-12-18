<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\Pathway;
use App\Modules\Admissions\Permissions;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use Carbon\CarbonImmutable;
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
        $attendance = InfoMeetingStats::attendance(array_map(fn (InfoMeeting $m) => $m->id, $items));
        $labels = self::labels(array_merge(array_map(fn (InfoMeeting $m) => $m->das_id, $items)));
        $users = User::query()->whereIn('id', array_filter(array_map(fn (InfoMeeting $m) => $m->responsible_user_id, $items)))->pluck('name', 'id');

        return [
            'data' => array_map(fn (InfoMeeting $m) => [
                ...self::summary($m),
                'das' => $labels[$m->das_id] ?? null,
                'responsible' => $m->responsible_user_id !== null ? ($users[$m->responsible_user_id] ?? null) : null,
                'counts' => $counts[$m->id] ?? self::emptyCounts(),
                'attendance' => $attendance[$m->id],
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
                'training_list' => $trainings,
                'trashed' => $meeting->trashed(),
            ],
            'counts' => self::counts([$meeting->id])[$meeting->id] ?? self::emptyCounts(),
            'entries' => $entries = self::entries($meeting),
            'training_summary' => self::trainingSummary($trainings, $entries),
            'entry_form' => ! $meeting->trashed() && (AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_MANAGE, $meeting) || AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_VALIDATE, $meeting)) ? EntryForm::fields($meeting, withNir: AdmissionsVisibility::nir($user)) : null,
            'link' => self::link($meeting),
            'can_open_link' => InfoMeetingLink::inWindow($meeting),
            'registrations' => InfoMeetingRegistrations::forMeeting($meeting),
            'stats' => InfoMeetingStats::forMeeting($meeting),
            'can_mark_attendance' => ! $meeting->trashed() && InfoMeetingRegistrations::canMark($meeting)
                && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_MANAGE, $meeting),
            'can_follow_up' => $followUp = InfoMeetingFollowUp::open($meeting)
                && (AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_MANAGE, $meeting)
                    || AdmissionsVisibility::allowsInfoMeeting($user, Permissions::POSITIONING_MANAGE, $meeting)),
            'follow_up_meetings' => $followUp ? self::nextMeetings($meeting, $user) : [],
            'pathways' => Pathway::options(),
            'can' => [
                'manage' => ! $meeting->trashed() && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_MANAGE, $meeting),
                'validate' => ! $meeting->trashed() && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::INFO_MEETINGS_VALIDATE, $meeting),
                'id_scan' => ! $meeting->trashed() && $user->can(Permissions::ID_SCAN),
                'send_tests' => ! $meeting->trashed() && AdmissionsVisibility::allowsInfoMeeting($user, Permissions::POSITIONING_MANAGE, $meeting),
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
    public static function options(?string $keepDasId = null): array
    {
        $items = fn (ReferenceList $list) => ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();
        // A DAS switched off is not offered, except the meeting's own.
        $das = array_values(array_filter($items(ReferenceList::Das), fn (array $d) => $d['value'] === $keepDasId || InfoMeetingDas::enabled($d['value'])));

        return [
            'das' => $das,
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
     * The records of the meeting, pending first (oldest first), then the
     * others (most recent review first). A validated record shows the CRM
     * person (its typed data are erased).
     *
     * @return list<array<string, mixed>>
     */
    public static function entries(InfoMeeting $meeting): array
    {
        $rows = $meeting->entries()->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByRaw("case when status = 'pending' then submitted_at end asc")->orderByDesc('reviewed_at')->get();
        $people = app(Fiches::class)->personLabels(array_values(array_filter($rows->pluck('person_id')->all())));
        $candidatures = Candidature::query()->whereIn('id', $rows->pluck('candidature_ids')->flatten()->all())
            ->get(['id', 'number', 'training_id'])->keyBy('id');

        return $rows->map(function (InfoMeetingEntry $e) use ($people, $candidatures): array {
            $data = $e->data ?? [];
            $typed = trim(((string) ($data['first_name'] ?? '')).' '.((string) ($data['last_name'] ?? '')));

            return [
                'id' => $e->id,
                'label' => $e->person_id !== null ? ($people[$e->person_id]['label'] ?? 'Personne supprimée') : ($typed !== '' ? $typed : 'Fiche'),
                'status' => $e->status,
                'source' => $e->source,
                'submitted_at' => $e->submitted_at->setTimezone('Europe/Paris')->format('H:i'),
                'training_count' => count((array) ($data['training_ids'] ?? [])),
                'candidatures' => count($e->candidature_ids),
                'birth_date' => is_string($data['birth_date'] ?? null) ? CarbonImmutable::parse($data['birth_date'])->format('d/m/Y') : null,
                'mobile' => is_string($data['mobile'] ?? null) ? $data['mobile'] : null,
                'candidature_links' => array_values(array_filter(array_map(fn (string $id) => isset($candidatures[$id])
                    ? ['number' => $candidatures[$id]->number, 'training_id' => $candidatures[$id]->training_id, 'url' => route('admissions.candidatures.show', $id)] : null, $e->candidature_ids))),
                'discard_reason' => $e->discard_reason,
            ];
        })->values()->all();
    }

    /**
     * Candidatures made per training presented.
     *
     * @param  list<array{id: string, title: string, active: bool}>  $trainings
     * @param  list<array<string, mixed>>  $entries
     * @return list<array{title: string, candidatures: int}>
     */
    private static function trainingSummary(array $trainings, array $entries): array
    {
        $counts = [];
        foreach ($entries as $entry) {
            foreach ($entry['candidature_links'] as $link) {
                $counts[$link['training_id']] = ($counts[$link['training_id']] ?? 0) + 1;
            }
        }

        return array_map(fn (array $t) => ['title' => $t['title'], 'candidatures' => $counts[$t['id']] ?? 0], $trainings);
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

    /**
     * The upcoming meetings $user may update that present one of the
     * trainings of $meeting: where « Réinscrire » may send its absent.
     *
     * @return list<array{id: string, label: string}>
     */
    private static function nextMeetings(InfoMeeting $meeting, User $user): array
    {
        $trainingIds = $meeting->trainingIds();

        return AdmissionsVisibility::infoMeetings(InfoMeeting::query(), $user, Permissions::INFO_MEETINGS_MANAGE)
            ->where('info_meetings.id', '<>', $meeting->id)->where('ends_at', '>=', now())
            ->whereIn('info_meetings.id', DB::table(InfoMeeting::TRAININGS_TABLE)->whereIn('training_id', $trainingIds)->select('info_meeting_id'))
            ->orderBy('starts_at')->limit(20)->get(['info_meetings.id', 'title', 'starts_at'])
            ->map(fn (InfoMeeting $m) => ['id' => $m->id, 'label' => $m->title.' · '.$m->starts_at->setTimezone('Europe/Paris')->format('d/m/Y H:i')])
            ->values()->all();
    }
}
