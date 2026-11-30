<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Users\User;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Todo\SessionsTodo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

/*
 * The two « À traiter » lines of the company booklet (pages to visa, legal
 * representative without e-mail) are counted on every page of the menu: a
 * number of queries independent of the number of booklets.
 */

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** An apprentice minor, his legal representative without e-mail, January signed by him (on paper), not visaed. */
function btqApprentice(): Candidature
{
    $c = bookletApprentice();
    Person::query()->whereKey($c->person_id)->update(['birth_date' => '2009-03-01']);
    $c->forceFill(['legal_representative' => ['last_name' => 'Durand', 'first_name' => 'Marc', 'relationship' => 'Père', 'email' => null]])->save();
    CompanyPages::page((string) $c->dossier_id, $c->person_id, '2027-01')->forceFill(['trainee_paper' => true])->save();

    return $c;
}

/** @return array{0: list<string>, 1: int, 2: int} the queries and both counts */
function btqQueries(User $user): array
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
    SessionsTodo::unvisaed($user);
    SessionsTodo::legalWithoutEmail($user);
    Cache::flush();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $visa = SessionsTodo::unvisaed($user);
    $legal = SessionsTodo::legalWithoutEmail($user);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();
    DB::flushQueryLog();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));

    return [$queries, $visa, $legal];
}

it('counts both company lines with a number of queries independent of the booklets', function () {
    $user = admin(twoFactor: true);
    btqApprentice();
    btqApprentice();
    [$few, $visa, $legal] = btqQueries($user);
    expect([$visa, $legal])->toBe([2, 2]);

    foreach (range(1, 4) as $i) {
        btqApprentice();
    }
    [$many, $visa, $legal] = btqQueries($user);

    expect([$visa, $legal])->toBe([6, 6])
        ->and(count($many))->toBe(count($few));
});
