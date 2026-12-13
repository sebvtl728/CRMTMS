<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Permissions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(now('Europe/Paris')->setDate(2027, 3, 15));
});

it('lists commitments with state and places, filtered by buyer, type, state, DAS', function () {
    $c = mkCommitment();
    mkLot($c, 10);
    mkCommitment(['reference' => 'CONV-1', 'title' => 'Convention 2026', 'type_id' => crmItem(ReferenceList::CommitmentType, 'Convention / subvention')->id,
        'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'buyer_organisation_id' => mkBuyer('France Travail')]);

    $this->actingAs(admin(twoFactor: true))->get('/marches')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('marches/index')
        ->has('commitments', 2)
        ->where('commitments.1.title', 'Convention 2026')
        ->where('commitments.1.state_label', 'Terminé')
        ->where('commitments.0.state_label', 'En cours')
        ->where('commitments.0.buyer', 'Région Grand Est')
        ->where('commitments.0.places.bought', 10)
        ->where('commitments.0.places.remaining', 10)
        ->has('options.buyers', 2));

    $this->get('/marches?state=current')->assertInertia(fn (Assert $p) => $p->has('commitments', 1)->where('commitments.0.id', $c->id));
    $this->get('/marches?buyer='.mkBuyer('France Travail'))->assertInertia(fn (Assert $p) => $p->has('commitments', 1)->where('commitments.0.title', 'Convention 2026'));
    $this->get('/marches?type='.crmItem(ReferenceList::CommitmentType, 'Marché')->id)->assertInertia(fn (Assert $p) => $p->has('commitments', 1)->where('commitments.0.id', $c->id));
    $this->get('/marches?das='.crmItem(ReferenceList::Das, 'Compétences transversales')->id)->assertInertia(fn (Assert $p) => $p->has('commitments', 0));
});

it('index runs in a bounded number of queries for 30 commitments', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/marches')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $this->actingAs(admin(twoFactor: true));
    mkCommitment(['reference' => 'R-0']);
    $count();
    $one = $count();
    foreach (range(1, 29) as $i) {
        mkCommitment(['reference' => "R-{$i}"]);
    }

    expect($count())->toBe($one);
});

it('shows lots, counts, linked sessions with unfunded warnings and linked fundings', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10, [l2Training()->id]);
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());
    $region = l2Dossier();
    l2Enrol($region, $session, Person::query()->create(['last_name' => 'A', 'first_name' => 'T', 'is_individual' => true]));
    $funding = l2Funding($region, ['funder_organisation_id' => $c->buyer_organisation_id]);
    app(FundingLinks::class)->attach($lot, $funding->id, admin());
    $opco = l2Dossier();
    l2Enrol($opco, $session, Person::query()->create(['last_name' => 'B', 'first_name' => 'T', 'is_individual' => true]));

    $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('marches/show')
        ->where('commitment.title', 'Formations qualifiantes hôtellerie 2027')
        ->where('commitment.max_amount', '120 000,00 €')
        ->where('commitment.state_label', 'En cours')
        ->has('lots', 1)
        ->where('lots.0.counts.entered', 1)
        ->where('lots.0.counts.remaining', 9)
        ->where('lots.0.covered_trainings.0.title', 'HACCP 3 jours')
        ->where('lots.0.sessions.0.id', $session->id)
        ->where('lots.0.sessions.0.unfunded', 1)
        ->where('lots.0.fundings.0.id', $funding->id)
        ->where('lots.0.fundings.0.dossier_number', $region->number)
        ->where('lots.0.fundings.0.funder_changed', false)
        ->where('can.manage', true));
});

it('store and update validate in French', function () {
    $this->actingAs(admin(twoFactor: true));
    $this->get('/marches/create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('marches/form')->where('commitment', null));

    $this->post('/marches', mkData(['ends_on' => '2026-01-01']))->assertSessionHasErrors(['ends_on' => 'La fin ne peut pas précéder le début.']);
    $this->post('/marches', mkData())->assertRedirect();
    $c = PublicCommitment::query()->firstOrFail();

    $this->get("/marches/{$c->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p->where('commitment.id', $c->id));
    $this->put("/marches/{$c->id}", mkData(['title' => '']))->assertSessionHasErrors(['title' => 'Indiquez l\'intitulé.']);
    $this->put("/marches/{$c->id}", mkData(['title' => 'Nouveau']))->assertRedirect("/marches/{$c->id}");
    expect($c->fresh()->title)->toBe('Nouveau');

    $this->post("/marches/{$c->id}/lots", ['number' => '2', 'title' => 'Lot 2', 'places' => 4])->assertRedirect();
    expect($c->lots()->count())->toBe(2);
});

it('answers 404 outside the scope of marches.view', function () {
    $c = mkCommitment();
    $user = l2User([Permissions::VIEW => AccessScope::Own, Permissions::MANAGE => AccessScope::Own]);

    $this->actingAs($user)->get("/marches/{$c->id}")->assertNotFound();
    $this->get('/marches/not-a-uuid')->assertNotFound();
    $this->get('/marches')->assertInertia(fn (Assert $p) => $p->has('commitments', 0));
});

it('answers 403 without marches.manage on write routes', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $this->actingAs(l2User([Permissions::VIEW => null]));

    $this->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.manage', false));
    $this->get('/marches/create')->assertForbidden();
    $this->post('/marches', mkData())->assertForbidden();
    $this->put("/marches/{$c->id}", mkData())->assertForbidden();
    $this->delete("/marches/{$c->id}")->assertForbidden();
    $this->post("/marches/{$c->id}/lots", ['number' => '2', 'title' => 'x'])->assertForbidden();
    $this->post("/marches/{$c->id}/lots/{$lot->id}/sessions", ['session_id' => l2Session()->id])->assertForbidden();
});

it('searches sessions the lot covers, then attaches and detaches one', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10, [l2Training()->id]);
    $session = l2Session();
    l2Session(l2Training('Excel', 'Compétences transversales'));
    $this->actingAs(admin(twoFactor: true));

    $this->getJson("/marches/{$c->id}/lots/{$lot->id}/sessions/search?q=")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $session->id);
    $this->post("/marches/{$c->id}/lots/{$lot->id}/sessions", ['session_id' => $session->id])->assertRedirect();
    expect(app(SessionLinks::class)->lotsOf([$session->id]))->toHaveKey($session->id);
    $this->delete("/marches/{$c->id}/sessions/{$session->id}")->assertRedirect();
    expect(app(SessionLinks::class)->lotsOf([$session->id]))->toBe([]);
});

it('tells in the session search which lot a session already belongs to', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10, [l2Training()->id]);
    $other = mkCommitment(['reference' => 'AUTRE-1', 'title' => 'Autre marché']);
    $otherLot = mkLot($other, 10, [l2Training()->id]);
    $session = l2Session();
    app(SessionLinks::class)->attach($otherLot, $session->id, admin());
    $free = l2Session();
    $this->actingAs(admin(twoFactor: true));

    $hits = collect($this->getJson("/marches/{$c->id}/lots/{$lot->id}/sessions/search?q=")->assertOk()->json())->keyBy('id');
    expect($hits[$session->id]['linked_lot'])->toContain('Autre marché')->toContain('Lot 1')
        ->and($hits[$free->id]['linked_lot'])->toBeNull();
});

it('answers 403 when the commitment is outside the scope of marches.manage', function () {
    $c = mkCommitment();
    $this->actingAs(l2User([Permissions::VIEW => null, Permissions::MANAGE => AccessScope::Own]));

    $this->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.manage', false));
    $this->get("/marches/{$c->id}/edit")->assertForbidden();
    $this->put("/marches/{$c->id}", mkData())->assertForbidden();
    $this->post("/marches/{$c->id}/lots", ['number' => '2', 'title' => 'x'])->assertForbidden();
    $this->post("/marches/{$c->id}/lots/{$c->lots()->value('id')}/sessions", ['session_id' => l2Session()->id])->assertForbidden();
});

it('shows the orders of each lot with what they order and consume, and the alerts', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 1);
    [$session, $seances] = cnSession(['2026-09-02']);
    [$a, $b] = cnFunded($c, $lot, $session, ['A', 'B']);
    cnPresent($seances, $a);
    $order = cnOrder($c, $lot, $session, ['number' => 'BC-001', 'places' => 2, 'hours' => '10', 'amount' => '150,00']);

    $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('alerts', [['kind' => 'overrun', 'label' => 'Lot 1 : 1 place de plus que le lot']])
        ->where('lots.0.orders.0.id', $order)
        ->where('lots.0.orders.0.number', 'BC-001')
        ->where('lots.0.orders.0.session_id', $session->id)
        ->where('lots.0.orders.0.hours', '10,00')
        ->where('lots.0.orders.0.amount', '150,00')
        ->where('lots.0.orders.0.ordered_label', ['places' => '2', 'hours' => '10 h', 'amount' => '150,00 €'])
        ->where('lots.0.orders.0.consumed_label', ['places' => '2', 'hours' => '3 h', 'amount' => '45,00 €'])
        ->where('lots.0.consumption.total_label', ['places' => '2', 'hours' => '3 h', 'amount' => '45,00 €'])
        ->where('lots.0.consumption.under_orders_label', ['places' => '2', 'hours' => '3 h', 'amount' => '45,00 €'])
        ->where('lots.0.consumption.ordered_label', ['places' => '2', 'hours' => '10 h', 'amount' => '150,00 €'])
        ->where('lots.0.consumption.without_order', [])
        ->where('commitment.consumption_label', ['places' => '2', 'hours' => '3 h', 'amount' => '45,00 €']));
});

it('filters the list on commitments with an alert and on mine', function () {
    $user = admin(twoFactor: true);
    $alerting = mkCommitment(['ends_on' => '2027-03-20', 'responsible_user_id' => $user->id]);
    mkCommitment(['reference' => 'CALME', 'title' => 'Calme', 'responsible_user_id' => $user->id]);
    mkCommitment(['reference' => 'AUTRE', 'title' => 'Autre', 'ends_on' => '2027-03-20']);

    $this->actingAs($user)->get('/marches?alerte=1&miens=1')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('commitments', 1)
        ->where('commitments.0.id', $alerting->id)
        ->where('commitments.0.alerts', 1)
        ->where('filters.alerte', '1')
        ->where('filters.miens', '1'));
    $this->get('/marches')->assertInertia(fn (Assert $p) => $p->has('commitments', 3));
});

it('writes hours in French, with a thousands separator and no useless decimals', function () {
    expect(CommitmentAlerts::hours(6400 * 60))->toBe('6 400 h')
        ->and(CommitmentAlerts::hours(4800 * 60 + 30))->toBe('4 800 h 30')
        ->and(CommitmentAlerts::hours(35 * 60))->toBe('35 h');

    $c = mkCommitment();
    $lot = mkLot($c);
    $lot->forceFill(['hours' => '6400'])->save();
    $this->actingAs(admin(twoFactor: true));
    $this->get("/marches/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('lots.0.hours_label', '6 400 h'));
});
