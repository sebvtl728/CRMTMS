<?php

use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/api.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/../Sessions/Support/lot2a.php';

beforeEach(function () {
    apiSetUp();
    plSetUp($this->tenant);
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00', 'Europe/Paris'));
    ApiSwitches::set('sessions.read', true, $this->admin);
    $this->secret = apiKey(['sessions.read']);
});

function apiSession(array $overrides = []): TrainingSession
{
    return l2Session(null, ['starts_on' => '2027-01-11', 'ends_on' => '2027-01-15', 'location_kind' => 'address', 'location_text' => '12 rue des Lilas, Annecy', ...$overrides]);
}

function apiCancel(TrainingSession $session): void
{
    $reason = apiReference(ReferenceList::CancelReason, 'Pas assez d\'inscrits');
    TrainingSession::query()->whereKey($session->id)->update(['status' => 'cancelled', 'cancel_reason_id' => $reason->id, 'cancelled_on' => '2026-12-17']);
}

/** Enrols $count people of a new dossier in $session, with $status. */
function apiEnrolMany(TrainingSession $session, int $count, EnrolmentStatus $status = EnrolmentStatus::Enrolled): void
{
    $dossier = l2Dossier();
    foreach (range(1, $count) as $i) {
        $enrolment = l2Enrol($dossier, $session, makePerson('Stagiaire'.$i.$status->value.$session->id));
        if ($status !== EnrolmentStatus::Enrolled) {
            Enrolment::query()->whereKey($enrolment->id)->update(['status' => $status->value, 'waitlist_position' => $status === EnrolmentStatus::Waitlisted ? $i : null]);
        }
    }
}

it('lists upcoming inter sessions with free seats', function () {
    $session = apiSession(['capacity' => 12, 'title' => 'HACCP janvier']);
    apiEnrolMany($session, 5);
    apiEnrolMany($session, 1, EnrolmentStatus::Waitlisted);
    apiEnrolMany($session, 1, EnrolmentStatus::Cancelled);

    $row = apiGet('sessions', $this->secret)->assertOk()->json('sessions.0');

    expect($row['id'])->toBe($session->id)
        ->and($row['intitule'])->toBe('HACCP janvier')
        ->and($row['debut'])->toBe('2027-01-11')
        ->and($row['fin'])->toBe('2027-01-15')
        ->and($row['capacite'])->toBe(12)
        ->and($row['inscrits'])->toBe(5)
        ->and($row['places_libres'])->toBe(7)
        ->and($row['lieu'])->toBe('12 rue des Lilas, Annecy')
        ->and(array_keys($row))->toBe(['id', 'formation_id', 'intitule', 'debut', 'fin', 'heures_prevues', 'lieu', 'modalite', 'statut', 'capacite', 'inscrits', 'places_libres']);
});

it('never lists intra, individual, cancelled or past sessions', function () {
    $kept = apiSession();
    apiSession(['kind' => 'intra', 'organisation_id' => Organisation::query()->create(['name' => 'Client'])->id]);
    $cancelled = apiSession();
    apiCancel($cancelled);
    apiSession(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-20']);

    $ids = collect(apiGet('sessions', $this->secret)->assertOk()->json('sessions'))->pluck('id')->all();
    expect($ids)->toBe([$kept->id]);
});

it('never gives a negative number of free seats', function () {
    $full = apiSession(['capacity' => 3]);
    apiEnrolMany($full, 4);

    expect(apiGet('sessions', $this->secret)->assertOk()->json('sessions.0.places_libres'))->toBe(0);
});

it('starts today in Paris', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 23:30', 'Europe/Paris'));
    $today = apiSession(['starts_on' => '2026-12-18', 'ends_on' => '2026-12-19']);

    expect(collect(apiGet('sessions', $this->secret)->assertOk()->json('sessions'))->pluck('id'))->toContain($today->id);
});

it('filters by training and dates, and refuses wrong dates', function () {
    $january = apiSession();
    $march = apiSession(['starts_on' => '2027-03-01', 'ends_on' => '2027-03-02']);

    $ids = fn (string $q) => collect(apiGet('sessions?'.$q, $this->secret)->assertOk()->json('sessions'))->pluck('id')->all();
    expect($ids('du=2027-02-01'))->toBe([$march->id])
        ->and($ids('au=2027-01-31'))->toBe([$january->id])
        ->and($ids('formation='.$january->training_id))->toHaveCount(2);

    apiGet('sessions?du=demain', $this->secret)->assertStatus(422);
    apiGet('sessions?du=2027-03-01&au=2027-01-01', $this->secret)->assertStatus(422)->assertJsonPath('erreur.code', 'donnees_invalides');
});

it('runs a constant number of queries', function () {
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        apiGet('sessions', $this->secret)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    foreach (range(1, 3) as $i) {
        apiEnrolMany(apiSession(['starts_on' => '2027-01-1'.$i, 'ends_on' => '2027-01-1'.$i]), 2);
    }
    apiGet('sessions', $this->secret)->assertOk(); // stamps the key's last use (once a minute)
    $few = $count();
    foreach (range(1, 12) as $i) {
        apiEnrolMany(apiSession(['starts_on' => '2027-02-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'ends_on' => '2027-02-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]), 2);
    }

    expect($count())->toBe($few);
});
