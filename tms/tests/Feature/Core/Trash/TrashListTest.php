<?php

use App\Modules\Core\Trash\TrashList;
use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Sessions\Resources\Room;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    inTenant();
    $this->savedSources = TrashSources::all();
    TrashSources::reset();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Paris'));
});

afterEach(function () {
    TrashSources::reset();
    foreach ($this->savedSources as $source) {
        TrashSources::register($source);
    }
});

/** A source over rooms whose name starts with $prefix (two fake types backed by the same table). */
function tlRoomSource(string $key, string $label, string $prefix): TrashSource
{
    return new TrashSource(
        key: $key,
        label: $label,
        morphAlias: (new Room)->getMorphClass(),
        list: fn (TrashQuery $q): array => $q->apply(Room::query()->where('name', 'like', $prefix.'%')
            ->when($q->search !== null, fn ($b) => $b->where('name', 'ilike', '%'.$q->search.'%')))
            ->get()
            ->map(fn (Room $r) => new TrashRow($r->id, $r->name, CarbonImmutable::parse($r->deleted_at)))
            ->all(),
        restore: fn (string $id) => null,
    );
}

/** A room trashed at $at (Paris), deleted by the authenticated user if any. */
function tlTrashedRoom(string $name, string $at): Room
{
    $room = Room::query()->create(['name' => $name, 'capacity' => 10, 'active' => true]);
    $room->delete();
    Room::withTrashed()->whereKey($room->id)->update(['deleted_at' => CarbonImmutable::parse($at, 'Europe/Paris')]);

    return $room;
}

it('merges sources newest first and pages with the cursor', function () {
    TrashSources::register(tlRoomSource('test.a', 'Type A', 'A'));
    TrashSources::register(tlRoomSource('test.b', 'Type B', 'B'));
    foreach (['A1' => '2027-02-01 10:00', 'A2' => '2027-02-03 10:00', 'A3' => '2027-02-05 10:00', 'B1' => '2027-02-02 10:00', 'B2' => '2027-02-05 10:00'] as $name => $at) {
        tlTrashedRoom($name, $at);
    }

    $seen = [];
    $cursor = null;
    $sizes = [];
    do {
        $page = app(TrashList::class)->page(null, null, null, $cursor, 2);
        $sizes[] = count($page['rows']);
        array_push($seen, ...array_column($page['rows'], 'title'));
        $cursor = $page['next'];
    } while ($cursor !== null);

    expect($sizes)->toBe([2, 2, 1])
        // Same instant: key desc (test.b before test.a).
        ->and($seen)->toBe(['B2', 'A3', 'A2', 'B1', 'A1']);
});

it('reads the deleter from the audit log in one query', function () {
    TrashSources::register(tlRoomSource('test.a', 'Type A', 'A'));
    $lea = userWithPermissions([]);
    $lea->forceFill(['name' => 'Léa Durand'])->save();
    Auth::login($lea);
    tlTrashedRoom('A-by-lea', '2027-02-01 10:00');
    Auth::logout();
    tlTrashedRoom('A-by-job', '2027-02-02 10:00');
    // Trashed without a journal line (e.g. a direct update).
    $unknown = Room::query()->create(['name' => 'A-unknown', 'capacity' => 10, 'active' => true]);
    Room::query()->whereKey($unknown->id)->update(['deleted_at' => CarbonImmutable::parse('2027-02-03 10:00', 'Europe/Paris')]);

    $auditQueries = 0;
    DB::listen(function ($q) use (&$auditQueries) {
        if (str_contains($q->sql, 'audit_logs')) {
            $auditQueries++;
        }
    });
    $rows = collect(app(TrashList::class)->page(null, null, null, null)['rows'])->keyBy('title');

    expect($rows['A-by-lea']['deleted_by'])->toBe('Léa Durand')
        ->and($rows['A-by-job']['deleted_by'])->toBe('Traitement automatique')
        ->and($rows['A-unknown']['deleted_by'])->toBe('Inconnu')
        ->and($auditQueries)->toBe(1);
});

it('isolates a failing source', function () {
    TrashSources::register(tlRoomSource('test.a', 'Type A', 'A'));
    TrashSources::register(new TrashSource('test.broken', 'Séances', 'room', fn () => throw new RuntimeException('boom'), fn () => null));
    tlTrashedRoom('A1', '2027-02-01 10:00');
    Log::spy();

    $page = app(TrashList::class)->page(null, null, null, null);

    expect($page['unavailable'])->toBe(['Séances'])
        ->and(array_column($page['rows'], 'title'))->toBe(['A1']);
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context === ['source' => 'test.broken', 'error' => RuntimeException::class])->once();
});

it('hides rows older than the retention limit', function () {
    TrashSources::register(tlRoomSource('test.a', 'Type A', 'A'));
    tlTrashedRoom('A-old', '2027-01-09 10:00');
    tlTrashedRoom('A-recent', '2027-01-11 10:00');
    tlTrashedRoom('A-before-launch', '2026-01-01 10:00');

    $this->travelTo(CarbonImmutable::parse('2028-01-10 10:00', 'Europe/Paris'));
    expect(array_column(app(TrashList::class)->page(null, null, null, null)['rows'], 'title'))->toBe(['A-recent']);

    $this->travelTo(CarbonImmutable::parse('2027-06-01 10:00', 'Europe/Paris'));
    $rows = collect(app(TrashList::class)->page(null, null, null, null)['rows'])->keyBy('title');
    expect($rows->keys()->all())->toBe(['A-recent', 'A-old', 'A-before-launch'])
        ->and($rows['A-before-launch']['expires_on'])->toBe('2027-12-15');
});

it('filters by type, date and search', function () {
    TrashSources::register(tlRoomSource('test.a', 'Type A', 'A'));
    TrashSources::register(tlRoomSource('test.b', 'Type B', 'B'));
    tlTrashedRoom('A-salle bleue', '2027-02-01 10:00');
    tlTrashedRoom('A-salle rouge', '2027-02-02 10:00');
    tlTrashedRoom('B-salle bleue', '2027-02-03 10:00');

    expect(array_column(app(TrashList::class)->page('test.a', null, null, null)['rows'], 'title'))->toBe(['A-salle rouge', 'A-salle bleue'])
        ->and(array_column(app(TrashList::class)->page(null, null, 'bleue', null)['rows'], 'title'))->toBe(['B-salle bleue', 'A-salle bleue'])
        ->and(array_column(app(TrashList::class)->page(null, CarbonImmutable::parse('2027-02-02 00:00', 'Europe/Paris'), null, null)['rows'], 'title'))->toBe(['B-salle bleue', 'A-salle rouge']);
});
