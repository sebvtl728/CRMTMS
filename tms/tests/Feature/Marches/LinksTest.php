<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Crm\People\Person;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Marches\Links\LotProposal;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

function mkPerson(string $last): Person
{
    return Person::query()->create(['last_name' => $last, 'first_name' => 'Test', 'is_individual' => true]);
}

it('attaches a session whose training the lot covers', function () {
    $haccp = l2Training();
    $lot = mkLot(mkCommitment(), 12, [$haccp->id]);
    $session = l2Session($haccp);

    app(SessionLinks::class)->attach($lot, $session->id, admin());

    expect(app(SessionLinks::class)->lotsOf([$session->id])[$session->id]->id)->toBe($lot->id);
});

it('refuses a session whose training the lot does not cover', function () {
    $lot = mkLot(mkCommitment(), 12, [l2Training()->id]);
    $session = l2Session(l2Training('Excel', 'Compétences transversales'));

    expect(fn () => app(SessionLinks::class)->attach($lot, $session->id, admin()))
        ->toThrow(ValidationException::class, 'La formation de cette session n\'est pas couverte par le lot.');
});

it('lets a lot without trainings cover any training', function () {
    $lot = mkLot(mkCommitment(), 12, []);
    $session = l2Session(l2Training('Excel', 'Compétences transversales'));

    app(SessionLinks::class)->attach($lot, $session->id, admin());
    expect(app(SessionLinks::class)->lotsOf([$session->id]))->toHaveKey($session->id);
});

it('refuses a session already filed under a lot, until it is detached', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $other = app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2', 'places' => 5, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin());
    $session = l2Session();
    app(SessionLinks::class)->attach($lot, $session->id, admin());

    expect(fn () => app(SessionLinks::class)->attach($other, $session->id, admin()))
        ->toThrow(ValidationException::class, 'Cette session est déjà rattachée à un lot.');
    app(SessionLinks::class)->detach($session->id, admin());
    app(SessionLinks::class)->attach($other, $session->id, admin());
    expect(app(SessionLinks::class)->lotsOf([$session->id])[$session->id]->id)->toBe($other->id);
});

it('refuses a session the user cannot view', function () {
    $lot = mkLot(mkCommitment());
    $session = l2Session(l2Training('Excel', 'Compétences transversales'));
    $user = l2User([SessionsPermissions::SESSIONS_VIEW => AccessScope::Das]);

    expect(fn () => app(SessionLinks::class)->attach($lot, $session->id, $user))->toThrow(NotFoundHttpException::class);
});

it('attaches a funding of the buyer only, never a refused one', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $dossier = l2Dossier();
    $ok = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);
    $opco = l2Funding($dossier);
    $refused = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id, 'status' => 'refused']);

    app(FundingLinks::class)->attach($lot, $ok->id, admin());
    expect(app(FundingLinks::class)->lotsOf([$ok->id])[$ok->id]->id)->toBe($lot->id)
        ->and(fn () => app(FundingLinks::class)->attach($lot, $opco->id, admin()))
        ->toThrow(ValidationException::class, 'Le financeur de ce financement n\'est pas l\'acheteur de l\'engagement.')
        ->and(fn () => app(FundingLinks::class)->attach($lot, $refused->id, admin()))
        ->toThrow(ValidationException::class, 'Un financement refusé ne se rattache pas.')
        ->and(fn () => app(FundingLinks::class)->attach($lot, $ok->id, admin()))
        ->toThrow(ValidationException::class, 'Ce financement est déjà rattaché à un lot.');

    app(FundingLinks::class)->detach($ok->id, admin());
    expect(app(FundingLinks::class)->lotsOf([$ok->id]))->toBe([]);
});

it('refuses a funding of a dossier the user cannot view', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $funding = l2Funding(l2Dossier(), ['funder_organisation_id' => $c->buyer_organisation_id]);
    $user = l2User([SessionsPermissions::DOSSIERS_VIEW => AccessScope::Own]);

    expect(fn () => app(FundingLinks::class)->attach($lot, $funding->id, $user))->toThrow(NotFoundHttpException::class);
});

it('proposes the lot when every covered session is filed under the same lot of that buyer', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $s1 = l2Session();
    $s2 = l2Session(null, ['starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']);
    app(SessionLinks::class)->attach($lot, $s1->id, admin());
    app(SessionLinks::class)->attach($lot, $s2->id, admin());
    $dossier = l2Dossier();
    l2Enrol($dossier, $s1, mkPerson('A'));
    l2Enrol($dossier, $s2, mkPerson('B'));
    $funding = l2Funding($dossier, ['funder_organisation_id' => $c->buyer_organisation_id]);

    expect(LotProposal::for($funding->id)?->id)->toBe($lot->id)
        ->and(DB::table('commitment_funding_links')->count())->toBe(0);
});

it('proposes nothing when the covered sessions span two lots, none, or another buyer', function () {
    $c = mkCommitment();
    $lot = mkLot($c);
    $other = app(CommitmentWriter::class)->saveLot($c, ['number' => '2', 'title' => 'Lot 2', 'places' => 5, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => []], admin());
    $s1 = l2Session();
    $s2 = l2Session(null, ['starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']);
    $s3 = l2Session(null, ['starts_on' => '2027-02-01', 'ends_on' => '2027-02-05']);
    app(SessionLinks::class)->attach($lot, $s1->id, admin());
    app(SessionLinks::class)->attach($other, $s2->id, admin());

    $two = l2Dossier();
    l2Enrol($two, $s1, mkPerson('A'));
    l2Enrol($two, $s2, mkPerson('B'));
    $none = l2Dossier();
    l2Enrol($none, $s3, mkPerson('C'));
    $opco = l2Dossier();
    l2Enrol($opco, $s1, mkPerson('D'));

    expect(LotProposal::for(l2Funding($two, ['funder_organisation_id' => $c->buyer_organisation_id])->id))->toBeNull()
        ->and(LotProposal::for(l2Funding($none, ['funder_organisation_id' => $c->buyer_organisation_id])->id))->toBeNull()
        ->and(LotProposal::for(l2Funding($opco)->id))->toBeNull();
});
