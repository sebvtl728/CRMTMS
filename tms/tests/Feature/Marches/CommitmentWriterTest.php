<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\TrainingUsage;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentState;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

/** The validation messages of $fn, keyed by field. */
function mkErrors(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return array_map(fn (array $m) => $m[0], $e->errors());
    }

    return [];
}

it('creates a commitment with a default single lot', function () {
    $admin = admin();
    $c = mkCommitment(by: $admin);

    expect($c->title)->toBe('Formations qualifiantes hôtellerie 2027')
        ->and($c->maxAmountCents())->toBe(12000000)
        ->and($c->created_by)->toBe($admin->id)
        ->and($c->lots()->get(['number', 'title', 'position'])->toArray())->toBe([['number' => '1', 'title' => 'Lot unique', 'position' => 1]]);
});

it('refuses a buyer that is not a funder of the directory', function () {
    $hotel = Organisation::query()->create(['name' => 'Hôtel du Parc']);

    expect(mkErrors(fn () => mkCommitment(['buyer_organisation_id' => $hotel->id])))
        ->toMatchArray(['buyer_organisation_id' => 'Choisissez un financeur de l\'annuaire.']);
});

it('refuses a duplicate reference for the same buyer only', function () {
    mkCommitment();

    expect(mkErrors(fn () => mkCommitment()))->toMatchArray(['reference' => 'Ce numéro existe déjà pour cet acheteur.'])
        ->and(mkCommitment(['buyer_organisation_id' => mkBuyer('Région Hauts-de-France')])->exists)->toBeTrue()
        ->and(mkCommitment(['reference' => null])->exists)->toBeTrue()
        ->and(mkCommitment(['reference' => null])->exists)->toBeTrue();
});

it('refuses an end before the start', function () {
    expect(mkErrors(fn () => mkCommitment(['ends_on' => '2026-12-31'])))->toMatchArray(['ends_on' => 'La fin ne peut pas précéder le début.']);
});

it('refuses to change the buyer while fundings are linked', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $funding = l2Funding(l2Dossier(), ['funder_organisation_id' => $c->buyer_organisation_id]);
    DB::table('commitment_funding_links')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenant()->id, 'lot_id' => $lot->id, 'funding_id' => $funding->id, 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => app(CommitmentWriter::class)->update($c, mkData(['buyer_organisation_id' => mkBuyer('Région Hauts-de-France')]), admin()))
        ->toThrow(UserFacingHttpException::class, 'Des financements de cet acheteur sont rattachés à cet engagement.');
    expect(app(CommitmentWriter::class)->update($c, mkData(['title' => 'Nouveau titre']), admin())->title)->toBe('Nouveau titre');
});

it('refuses to remove a training from a lot while a session of it is linked', function () {
    $haccp = l2Training();
    $excel = l2Training('Excel', 'Compétences transversales');
    $c = mkCommitment();
    $lot = mkLot($c, 12, [$haccp->id, $excel->id]);
    $session = l2Session($haccp);
    DB::table('commitment_session_links')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenant()->id, 'lot_id' => $lot->id, 'training_session_id' => $session->id, 'created_at' => now(), 'updated_at' => now()]);

    expect(mkErrors(fn () => mkLot($c, 12, [$excel->id])))->toMatchArray(['training_ids' => 'Une session de cette formation est rattachée au lot.'])
        ->and($lot->fresh()->trainingIds())->toEqualCanonicalizing([$haccp->id, $excel->id])
        ->and(mkLot($c, 12, [$haccp->id])->trainingIds())->toBe([$haccp->id]);
});

it('refuses to delete a lot with links, deletes it otherwise', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $other = app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2', 'places' => 5, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin());
    $session = l2Session();
    DB::table('commitment_session_links')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => tenant()->id, 'lot_id' => $lot->id, 'training_session_id' => $session->id, 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => app(CommitmentWriter::class)->deleteLot($lot, admin()))->toThrow(UserFacingHttpException::class, 'Ce lot a des sessions, des financements ou des bons de commande rattachés.');
    app(CommitmentWriter::class)->deleteLot($other, admin());
    expect($c->lots()->pluck('number')->all())->toBe(['1'])
        ->and(mkErrors(fn () => app(CommitmentWriter::class)->saveLot($c, ['number' => '1', 'title' => 'Doublon', 'places' => null, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin())))
        ->toMatchArray(['number' => 'Ce numéro de lot existe déjà.']);
});

it('keeps a training used by a lot in the catalogue', function () {
    $excel = l2Training('Excel', 'Compétences transversales');
    expect(TrainingUsage::isUsed($excel->id))->toBeFalse();
    mkLot(mkCommitment(), 12, [$excel->id]);
    expect(TrainingUsage::isUsed($excel->id))->toBeTrue();
});

it('reads its state in Paris days', function () {
    $c = mkCommitment();
    expect($c->state(CarbonImmutable::parse('2026-12-31')))->toBe(CommitmentState::Upcoming)
        ->and($c->state(CarbonImmutable::parse('2027-01-01')))->toBe(CommitmentState::Current)
        ->and($c->state(CarbonImmutable::parse('2027-12-31')))->toBe(CommitmentState::Current)
        ->and($c->state(CarbonImmutable::parse('2028-01-01')))->toBe(CommitmentState::Ended)
        ->and(CommitmentState::Current->label())->toBe('En cours');
});

it('shows a commitment according to the scope of the right', function () {
    $hotel = crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id;
    $owner = l2User([Permissions::VIEW => AccessScope::Own]);
    $das = l2User([Permissions::VIEW => AccessScope::Das]);
    DB::table('user_das')->insert(['tenant_id' => tenant()->id, 'user_id' => $das->id, 'das_id' => $hotel]);
    $all = l2User([Permissions::VIEW => null]);
    $none = l2User([]);

    $mine = mkCommitment(['responsible_user_id' => $owner->id, 'das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id]);
    $inDas = mkCommitment(['reference' => 'B']);
    $noDas = mkCommitment(['reference' => 'C', 'das_id' => null]);

    $ids = fn ($u) => MarchesVisibility::commitments($u, Permissions::VIEW)->orderBy('reference')->pluck('id')->all();
    expect($ids($owner))->toBe([$mine->id])
        ->and($ids($das))->toBe([$inDas->id])
        ->and($ids($all))->toEqualCanonicalizing([$mine->id, $inDas->id, $noDas->id])
        ->and($ids($none))->toBe([])
        ->and(MarchesVisibility::allows($das, Permissions::VIEW, $noDas))->toBeFalse();
});

it('journals a commitment without its notes in clear', function () {
    $c = mkCommitment(['notes' => 'Interlocutrice : Mme Durand']);
    $log = AuditLog::query()->where('auditable_id', $c->id)->where('event', 'created')->sole();
    expect($log->new_values['notes'])->toBe('[donnée personnelle]')
        ->and(json_encode($log->new_values))->not->toContain('Durand');
});

it('refuses to delete a commitment that has links', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    app(SessionLinks::class)->attach($lot, l2Session()->id, admin());

    expect(fn () => app(CommitmentWriter::class)->delete($c, admin()))
        ->toThrow(UserFacingHttpException::class, 'Cet engagement a des sessions, des financements ou des bons de commande rattachés : détachez-les d\'abord.');
    expect($c->fresh()->trashed())->toBeFalse();
});

/** @param array<string, mixed> $overrides */
function mkSessionLot(PublicCommitment $c, array $overrides = []): CommitmentLot
{
    return app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'MOAIJ', 'places' => null, 'unit_price' => '16 000,00',
        'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Session (forfait)')->id, 'hours' => null, 'training_ids' => [],
        'sessions' => 22, 'cancellation_rate' => '10', ...$overrides], admin());
}

it('saves the planned sessions and the cancellation rate of a session lot', function () {
    $lot = mkSessionLot(mkCommitment());

    expect($lot->fresh()->sessions)->toBe(22)
        ->and($lot->fresh()->cancellation_rate)->toBe('10.00')
        ->and($lot->unitPriceCents())->toBe(1600000)
        ->and($lot->fresh()->unit())->toBe('session');
});

it('ignores the cancellation rate of a lot priced otherwise', function () {
    $lot = mkSessionLot(mkCommitment(), ['pricing_unit_id' => crmItem(ReferenceList::PricingUnit, 'Heure stagiaire')->id]);

    expect($lot->fresh()->cancellation_rate)->toBeNull()->and($lot->fresh()->unit())->toBe('hour');
});

it('refuses a rate outside 0 to 100', function () {
    $c = mkCommitment();

    expect(mkErrors(fn () => mkSessionLot($c, ['cancellation_rate' => '100,5'])))->toBe(['cancellation_rate' => 'Taux invalide (0 à 100).']);
});

it('refuses a session lot on a commitment billed per dossier, both ways', function () {
    $perDossier = mkCommitment(['reference' => 'D-1', 'billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, 'Par dossier')->id]);
    expect(mkErrors(fn () => mkSessionLot($perDossier)))->toBe(['pricing_unit_id' => CommitmentWriter::SESSION_PER_DOSSIER]);

    $global = mkCommitment(['reference' => 'G-1']);
    mkSessionLot($global);
    expect(mkErrors(fn () => app(CommitmentWriter::class)->update($global, mkData(['reference' => 'G-1',
        'billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, 'Par dossier')->id]), admin())))
        ->toBe(['billing_mode_id' => CommitmentWriter::SESSION_PER_DOSSIER]);
});
