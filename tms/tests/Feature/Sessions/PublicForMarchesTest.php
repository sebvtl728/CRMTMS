<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\SessionLookup;
use App\Modules\Sessions\Sessions\SessionWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/lot2a.php';
require_once __DIR__.'/Support/planning.php';

beforeEach(function () {
    plSetUp();
});

function pmPerson(string $last): Person
{
    return Person::query()->create(['last_name' => $last, 'first_name' => 'Test', 'is_individual' => true]);
}

/** Ids of the enrolments a funding covers, sorted. */
function pmCovered(string $fundingId): array
{
    return collect(Billing::fundingCoverage([$fundingId])[$fundingId]['enrolments'])->pluck('id')->sort()->values()->all();
}

it('covers the targeted enrolment only', function () {
    $session = l2Session();
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, $session, pmPerson('A'));
    l2Enrol($dossier, $session, pmPerson('B'));
    $funding = l2Funding($dossier, ['enrolment_id' => $a->id]);

    $coverage = Billing::fundingCoverage([$funding->id])[$funding->id];
    expect($coverage['enrolments'])->toBe([['id' => $a->id, 'status' => $a->fresh()->status->value, 'training_session_id' => $session->id]])
        ->and($coverage['status'])->toBe('requested')
        ->and($coverage['dossier_id'])->toBe($dossier->id);
});

it('covers the non cancelled enrolments of the targeted line', function () {
    $session = l2Session();
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, $session, pmPerson('A'));
    $b = l2Enrol($dossier, $session, pmPerson('B'));
    Enrolment::query()->whereKey($b->id)->update(['status' => 'cancelled']);
    $funding = l2Funding($dossier, ['dossier_line_id' => $dossier->lines()->firstOrFail()->id]);

    expect(pmCovered($funding->id))->toBe([$a->id]);
});

it('covers every non cancelled enrolment of a dossier-wide funding', function () {
    $s1 = l2Session();
    $s2 = l2Session(null, ['starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']);
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, $s1, pmPerson('A'));
    $b = l2Enrol($dossier, $s2, pmPerson('B'));
    $funding = l2Funding($dossier);

    expect(pmCovered($funding->id))->toBe(collect([$a->id, $b->id])->sort()->values()->all());
});

it('leaves out the enrolments of trashed sessions', function () {
    $s1 = l2Session();
    $s2 = l2Session(null, ['starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']);
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, $s1, pmPerson('A'));
    l2Enrol($dossier, $s2, pmPerson('B'));
    DB::table('training_sessions')->where('id', $s2->id)->update(['deleted_at' => now()]);
    $funding = l2Funding($dossier);

    expect(pmCovered($funding->id))->toBe([$a->id]);
});

it('lists the fundings of a dossier with the sessions they cover', function () {
    $session = l2Session();
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, $session, pmPerson('A'));
    $funding = l2Funding($dossier, ['enrolment_id' => $a->id, 'funding_type_id' => crmItem(ReferenceList::FundingType, 'Région')->id]);

    expect(Billing::fundingsOfDossier($dossier->id))->toBe([[
        'id' => $funding->id,
        'funder_organisation_id' => $funding->funder_organisation_id,
        'type_label' => 'Région',
        'amount_cents' => 60000,
        'status' => 'requested',
        'status_label' => 'Demandé',
        'agreement_number' => null,
        'session_ids' => [$session->id],
    ]]);
});

it('gives the sessions keyed by id, labelled, without trashed ones', function () {
    $session = l2Session(null, ['title' => 'Commis – entrée de décembre']);
    $trashed = l2Session();
    DB::table('training_sessions')->where('id', $trashed->id)->update(['deleted_at' => now()]);

    $many = SessionLookup::many([$session->id, $trashed->id]);
    expect(array_keys($many))->toBe([$session->id])
        ->and($many[$session->id])->toMatchArray([
            'id' => $session->id, 'label' => "Commis – entrée de décembre ({$session->number})", 'number' => $session->number,
            'training_id' => $session->training_id, 'das_id' => $session->das_id, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-09', 'status' => 'planned',
            'capacity' => 10, 'planned_hours' => '21.00',
        ]);
});

it('searches only the sessions in the DAS of a das-scoped viewer', function () {
    $mine = l2Session(l2Training('HACCP 3 jours', 'Hôtellerie-restauration'));
    $other = l2Session(l2Training('Excel', 'Compétences transversales'));
    $viewer = l2User([Permissions::SESSIONS_VIEW => AccessScope::Das]);
    DB::table('user_das')->insert(['tenant_id' => tenant()->id, 'user_id' => $viewer->id, 'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id]);

    $ids = collect(SessionLookup::search($viewer, ''))->pluck('id')->all();
    expect($ids)->toBe([$mine->id])
        ->and(SessionLookup::canView($viewer, $mine->id))->toBeTrue()
        ->and(SessionLookup::canView($viewer, $other->id))->toBeFalse()
        ->and(collect(SessionLookup::search(admin(), 'Excel'))->pluck('id')->all())->toBe([$other->id])
        ->and(collect(SessionLookup::search(admin(), '', [$mine->training_id]))->pluck('id')->all())->toBe([$mine->id]);
});

it('reads many sessions and the coverage of many fundings in bounded queries', function () {
    $sessions = collect(range(1, 30))->map(fn () => l2Session());
    $dossier = l2Dossier();
    $fundings = $sessions->take(30)->map(function ($s, $i) use ($dossier) {
        $e = l2Enrol($dossier, $s, pmPerson("P{$i}"));

        return l2Funding($dossier, ['enrolment_id' => $e->id]);
    });

    DB::enableQueryLog();
    SessionLookup::many($sessions->pluck('id')->all());
    $sessionsQueries = count(DB::getQueryLog());
    DB::flushQueryLog();
    Billing::fundingCoverage($fundings->pluck('id')->all());
    $coverageQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($sessionsQueries)->toBeLessThanOrEqual(3)->and($coverageQueries)->toBeLessThanOrEqual(3);
});

it('gives the cancel reason and day of a cancelled session', function () {
    $session = l2Session();
    $reason = crmItem(ReferenceList::CancelReason, 'Demande du client');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 10:00', 'Europe/Paris'));
    app(SessionWriter::class)->cancel($session, $reason->id);
    CarbonImmutable::setTestNow();

    expect(SessionLookup::many([$session->id])[$session->id])->toMatchArray([
        'status' => 'cancelled', 'cancel_reason_id' => $reason->id, 'cancelled_on' => '2026-11-15',
    ])->and(SessionLookup::many([l2Session()->id]))->each->toMatchArray(['cancel_reason_id' => null, 'cancelled_on' => null]);
});

it('lists every enrolment of sessions whatever its state', function () {
    $session = l2Session();
    $dossier = l2Dossier();
    $a = l2Enrol($dossier, $session, pmPerson('A'));
    $b = l2Enrol($dossier, $session, pmPerson('B'));
    DB::table('enrolments')->where('id', $b->id)->update(['status' => 'cancelled']);
    $trashed = l2Session();
    l2Enrol($dossier, $trashed, pmPerson('C'));
    DB::table('training_sessions')->where('id', $trashed->id)->update(['deleted_at' => now()]);

    $rows = SessionLookup::enrolmentsOfSessions([$session->id, $trashed->id]);
    expect(array_keys($rows))->toBe([$session->id])
        ->and(collect($rows[$session->id])->sortBy('id')->values()->all())->toBe(collect([
            ['id' => $a->id, 'status' => $a->fresh()->status->value], ['id' => $b->id, 'status' => 'cancelled'],
        ])->sortBy('id')->values()->all());
});
