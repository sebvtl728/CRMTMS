<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Trash\TrashQuery;
use App\Modules\Core\Trash\TrashRow;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Resources\Room;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    inTenant();
    $this->savedSources = TrashSources::all();
    TrashSources::reset();
    $this->restored = [];
    TrashSources::register(new TrashSource(
        key: 'test.room',
        label: 'Salle',
        morphAlias: (new Room)->getMorphClass(),
        list: fn (TrashQuery $q): array => $q->apply(Room::query())->get()
            ->map(fn (Room $r) => new TrashRow($r->id, $r->name, CarbonImmutable::parse($r->deleted_at)))->all(),
        restore: function (string $id, User $by): ?string {
            if (Room::withTrashed()->findOrFail($id)->name === 'Refusée') {
                throw new UserFacingHttpException(409, 'Restaurez d\'abord la session « S-2026-0001 » (Administration › Corbeille).');
            }
            Room::withTrashed()->findOrFail($id)->restore();
            $this->restored[] = $id;

            return null;
        },
    ));
});

afterEach(function () {
    TrashSources::reset();
    foreach ($this->savedSources as $source) {
        TrashSources::register($source);
    }
});

function tpTrashedRoom(string $name): Room
{
    $room = Room::query()->create(['name' => $name, 'capacity' => 10, 'active' => true]);
    $room->delete();

    return $room;
}

it('is refused without trash.manage', function () {
    $this->actingAs(direction(twoFactor: true))->get('/admin/corbeille')->assertForbidden();
});

it('shows the administrator the types and the rows', function () {
    tpTrashedRoom('Salle bleue');

    $this->actingAs(admin(twoFactor: true))->get('/admin/corbeille')
        ->assertInertia(fn (AssertableInertia $p) => $p->component('admin/trash/index')
            ->where('types', [['key' => 'test.room', 'label' => 'Salle']])
            ->where('rows.0.title', 'Salle bleue')
            ->where('rows.0.type', 'Salle')
            ->where('next', null)
            ->where('unavailable', []));
});

it('restores through the source, journals trash.restored and says so', function () {
    $room = tpTrashedRoom('Salle bleue');

    $this->actingAs(admin(twoFactor: true))->from('/admin/corbeille')
        ->post("/admin/corbeille/test.room/{$room->id}", [], ['X-Inertia' => 'true'])
        ->assertRedirect('/admin/corbeille')->assertSessionHas('status', 'Restauré.');

    expect($this->restored)->toBe([$room->id])
        ->and(AuditLog::query()->where('event', 'trash.restored')->sole()->new_values)->toEqualCanonicalizing(['type' => 'test.room', 'id' => $room->id]);
});

it('brings a refusal back as the French message', function () {
    $room = tpTrashedRoom('Refusée');

    $this->actingAs(admin(twoFactor: true))->from('/admin/corbeille')
        ->post("/admin/corbeille/test.room/{$room->id}", [], ['X-Inertia' => 'true'])
        ->assertRedirect('/admin/corbeille')
        ->assertSessionHas('error', 'Restaurez d\'abord la session « S-2026-0001 » (Administration › Corbeille).');

    expect(AuditLog::query()->where('event', 'trash.restored')->exists())->toBeFalse();
});

it('answers 404 for an unknown type', function () {
    $this->actingAs(admin(twoFactor: true))->post('/admin/corbeille/nope/'.str()->uuid())->assertNotFound();
});

it('gives trash.manage to the administrator by default', function () {
    expect(Permissions::defaultsFor(Role::AdminOrganisme))->toContain(Permissions::TRASH_MANAGE)
        ->and(admin()->can(Permissions::TRASH_MANAGE))->toBeTrue()
        ->and(direction()->can(Permissions::TRASH_MANAGE))->toBeFalse();
});
