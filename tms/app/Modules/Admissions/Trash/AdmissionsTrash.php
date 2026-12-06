<?php

namespace App\Modules\Admissions\Trash;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\DossierRestoreGuards;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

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
        DossierRestoreGuards::register('admissions.candidature', AdmissionsRestorer::dossierRefusal(...));
    }

    /** @return list<TrashRow> */
    private static function candidatures(TrashQuery $q): array
    {
        $rows = $q->apply(Candidature::query())->get();
        $people = app(Fiches::class)->personLabels(array_values(array_unique($rows->pluck('person_id')->all())));
        $rows = $rows->map(fn (Candidature $c) => new TrashRow($c->id, 'Candidature '.$c->number, CarbonImmutable::parse($c->deleted_at),
            $people[$c->person_id]['label'] ?? null, route('admissions.candidatures.show', $c->id)));
        if ($q->search === null) {
            return $rows->all();
        }

        return $rows->filter(fn (TrashRow $r) => Str::contains($r->title.' '.$r->detail, $q->search, ignoreCase: true))->values()->all();
    }

    /** @return list<TrashRow> */
    private static function onlineTests(TrashQuery $q): array
    {
        return $q->apply(OnlineTest::query()->when($q->search, fn (Builder $b, string $s) => $b->where('title', 'ilike', '%'.addcslashes($s, '%_\\').'%')))->get()
            ->map(fn (OnlineTest $t) => new TrashRow($t->id, $t->title, CarbonImmutable::parse($t->deleted_at)))->all();
    }
}
