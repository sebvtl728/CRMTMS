<?php

namespace App\Modules\Admissions\Trash;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\InfoMeetings\InfoMeeting;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\DossierRestoreGuards;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Admissions types in the administrator's trash (spec 2026-12-06 § 6.3).
 * Only online tests never sent are deleted for good after 12 months.
 */
final class AdmissionsTrash
{
    public static function register(): void
    {
        $restorer = fn () => app(AdmissionsRestorer::class);

        TrashSources::register(new TrashSource('admissions.candidature', 'Candidature', (new Candidature)->getMorphClass(),
            self::candidatures(...), fn (string $id) => $restorer()->candidature($id)));
        TrashSources::register(new TrashSource('admissions.online_test', 'Test en ligne', (new OnlineTest)->getMorphClass(),
            self::onlineTests(...), fn (string $id) => $restorer()->onlineTest($id), AdmissionsRestorer::purgeOnlineTests(...)));
        TrashSources::register(new TrashSource('admissions.info_meeting', 'Info collective', (new InfoMeeting)->getMorphClass(),
            self::infoMeetings(...), fn (string $id) => $restorer()->infoMeeting($id)));
        DossierRestoreGuards::register('admissions.candidature', AdmissionsRestorer::dossierRefusal(...));
    }

    /** @return list<TrashRow> */
    private static function candidatures(TrashQuery $q): array
    {
        $fiches = app(Fiches::class);
        $rows = $q->apply(Candidature::query()->when($q->search, fn (Builder $b, string $s) => $b->where(fn (Builder $w) => $w
            ->where('number', 'ilike', '%'.addcslashes($s, '%_\\').'%')->orWhereIn('person_id', $fiches->personIdsNamed($s)))))->get();
        $people = $fiches->personLabels(array_values(array_unique($rows->pluck('person_id')->all())));

        return $rows->map(fn (Candidature $c) => new TrashRow($c->id, 'Candidature '.$c->number, CarbonImmutable::parse($c->deleted_at),
            $people[$c->person_id]['label'] ?? null, route('admissions.candidatures.show', $c->id)))->all();
    }

    /** @return list<TrashRow> */
    private static function infoMeetings(TrashQuery $q): array
    {
        return $q->apply(InfoMeeting::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', '%'.addcslashes($s, '%_\\').'%')))->get()
            ->map(fn (InfoMeeting $m) => new TrashRow($m->id, $m->title, CarbonImmutable::parse($m->deleted_at),
                $m->starts_at->setTimezone('Europe/Paris')->format('d/m/Y'), route('admissions.info-meetings.show', $m->id)))->all();
    }

    /** @return list<TrashRow> */
    private static function onlineTests(TrashQuery $q): array
    {
        return $q->apply(OnlineTest::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', '%'.addcslashes($s, '%_\\').'%')))->get()
            ->map(fn (OnlineTest $t) => new TrashRow($t->id, $t->title, CarbonImmutable::parse($t->deleted_at)))->all();
    }
}
