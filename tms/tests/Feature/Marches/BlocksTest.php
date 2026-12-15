<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\FicheBlocks;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Permissions;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Public\DossierBlocks;
use App\Modules\Sessions\Public\SessionBlocks;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(now('Europe/Paris')->setDate(2027, 3, 15));
});

function mkBlock(array $blocks, string $key): ?array
{
    return collect($blocks)->firstWhere('key', $key);
}

function mkPeople(string $last): Person
{
    return Person::query()->create(['last_name' => $last, 'first_name' => 'Test', 'is_individual' => true]);
}

it('session block shows the linked lot and its remaining places', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());

    $block = mkBlock(SessionBlocks::for($session->id, admin()), 'marches.session');
    expect($block['component'])->toBe('marches.session')
        ->and($block['props']['linked']['lot_id'])->toBe($lot->id)
        ->and($block['props']['linked']['commitment_title'])->toBe('Formations qualifiantes hôtellerie 2027')
        ->and($block['props']['linked']['counts']['remaining'])->toBe(10);
});

it('session block offers the lots of current commitments covering the training', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10, [l2Training()->id]);
    $other = mkCommitment(['reference' => 'X']);
    mkLot($other, 5, [l2Training('Excel', 'Compétences transversales')->id]);
    mkCommitment(['reference' => 'OLD', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31']);
    $session = l2Session();

    $props = mkBlock(SessionBlocks::for($session->id, admin()), 'marches.session')['props'];
    expect($props['linked'])->toBeNull()
        ->and(array_column($props['choices'], 'lot_id'))->toBe([$lot->id])
        ->and($props['can_manage'])->toBeTrue();
});

it('session block is null without marches.view', function () {
    $session = l2Session();
    $user = l2User([SessionsPermissions::SESSIONS_VIEW => null]);

    expect(mkBlock(SessionBlocks::for($session->id, $user), 'marches.session'))->toBeNull();
});

it('dossier field sits in the Informations card and lists only the fundings of a buyer', function () {
    $c = mkCommitment();
    mkLot($c);
    $dossier = l2Dossier();
    $region = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    l2Funding($dossier);

    $block = mkBlock(DossierBlocks::for($dossier->id, admin()), 'marches.dossier');
    expect($block['placement'])->toBe('info')
        ->and($block['component'])->toBe('marches.dossier')
        ->and(array_column($block['props']['fundings'], 'id'))->toBe([$region->id]);

    expect(mkBlock(DossierBlocks::for(l2Dossier()->id, admin()), 'marches.dossier'))->toBeNull();
});

it('dossier field preselects the proposed lot without writing', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());
    $dossier = l2Dossier();
    l2Enrol($dossier, $session, mkPeople('A'));
    l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);

    $props = mkBlock(DossierBlocks::for($dossier->id, admin()), 'marches.dossier')['props'];
    expect($props['current_lot_id'])->toBeNull()
        ->and($props['proposed_lot_id'])->toBe($lot->id)
        ->and(DB::table('commitment_funding_links')->count())->toBe(0);
});

it('choosing a lot on the dossier links its fundings by the buyer, clearing it detaches them', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $dossier = l2Dossier();
    $a = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    $b = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id, 'amount' => '100,00']);
    $refused = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id, 'status' => 'refused']);
    $opco = l2Funding($dossier);
    $this->actingAs(admin(twoFactor: true));

    $this->put("/marches/dossiers/{$dossier->id}/lot", ['lot_id' => $lot->id])->assertRedirect();
    expect(array_keys(app(FundingLinks::class)->lotsOf([$a->id, $b->id, $refused->id, $opco->id])))->toEqualCanonicalizing([$a->id, $b->id])
        ->and(mkBlock(DossierBlocks::for($dossier->id, admin()), 'marches.dossier')['props']['current_lot_id'])->toBe($lot->id);

    $this->put("/marches/dossiers/{$dossier->id}/lot", ['lot_id' => null])->assertRedirect();
    expect(app(FundingLinks::class)->lotsOf([$a->id, $b->id]))->toBe([]);
});

it('refuses a lot on a dossier without funding by its buyer, or out of scope', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $dossier = l2Dossier();
    l2Funding($dossier);
    $this->actingAs(admin(twoFactor: true));

    $this->put("/marches/dossiers/{$dossier->id}/lot", ['lot_id' => $lot->id])
        ->assertSessionHasErrors(['lot_id' => 'Ajoutez d\'abord au dossier un financement de l\'acheteur de ce marché.']);

    $this->actingAs(l2User([Permissions::VIEW => null, Permissions::MANAGE => null, SessionsPermissions::DOSSIERS_VIEW => AccessScope::Own]))
        ->put("/marches/dossiers/{$dossier->id}/lot", ['lot_id' => $lot->id])->assertNotFound();
});

it('funder fiche lists its commitments with places', function () {
    $c = mkCommitment();
    mkLot($c, 10);
    app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2', 'places' => 5, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin());

    $block = mkBlock(FicheBlocks::for('organisation', $c->buyer_organisation_id, admin()), 'marches.funder');
    expect($block['title'])->toBe('Marchés publics')
        ->and($block['rows'][0]['title'])->toBe('Formations qualifiantes hôtellerie 2027')
        ->and($block['rows'][0]['meta'])->toBe('0 / 15 places')
        ->and($block['rows'][0]['badge'])->toBe('En cours')
        ->and($block['rows'][0]['href'])->toBe("/marches/{$c->id}");
});

it('refuses to detach or replace from the dossier a link of a commitment outside the manage scope', function () {
    $c = mkCommitment(['das_id' => crmItem(ReferenceList::Das, 'Compétences transversales')->id]);
    $lot = mkLot($c);
    $dossier = l2Dossier();
    $funding = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    app(FundingLinks::class)->attach($lot, $funding->id, admin());
    $mine = mkCommitment(['reference' => 'MINE'], null);
    $user = l2User([Permissions::VIEW => null, Permissions::MANAGE => AccessScope::Own, SessionsPermissions::DOSSIERS_VIEW => null]);
    $mine->forceFill(['responsible_user_id' => $user->id])->save();
    $myLot = mkLot($mine);
    $this->actingAs($user);

    $this->put("/marches/dossiers/{$dossier->id}/lot", ['lot_id' => null])->assertForbidden();
    $this->put("/marches/dossiers/{$dossier->id}/lot", ['lot_id' => $myLot->id])->assertForbidden();
    expect(app(FundingLinks::class)->lotsOf([$funding->id])[$funding->id]->id)->toBe($lot->id);
});

it('session block shows the order of the session and its consumption', function () {
    $c = mkCommitment();
    $lot = mkLot($c, 10);
    [$session, $seances] = cnSession(['2026-09-02']);
    [$a] = cnFunded($c, $lot, $session, ['A']);
    cnPresent($seances, $a);
    cnOrder($c, $lot, $session, ['number' => 'BC-042', 'places' => 8, 'hours' => '24', 'amount' => '360,00']);

    $block = mkBlock(SessionBlocks::for($session->id, admin()), 'marches.session');

    expect($block['props']['linked']['order'])->toBe([
        'number' => 'BC-042',
        'bill_to' => null,
        'sessions_label' => null,
        'ordered' => ['places' => '8', 'hours' => '24 h', 'amount' => '360,00 €'],
        'consumed' => ['places' => '1', 'hours' => '3 h', 'amount' => '45,00 €'],
    ]);
});
