<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\SessionsServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/lot2a.php';

beforeEach(function () {
    inTenant();
    CrmServiceProvider::registerReferenceUsage();
    SessionsServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

function fuPage(array $attributes = []): FollowUpPage
{
    $dossier = Dossier::query()->first() ?? l2Dossier();
    $person = Person::query()->first() ?? Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);

    return FollowUpPage::query()->create([
        'dossier_id' => $dossier->id, 'person_id' => $person->id, 'part' => FollowUpPage::CENTRE, 'month' => '2027-02-01',
        ...$attributes,
    ]);
}

it('refuses two centre pages of the same dossier, person and month', function () {
    $first = fuPage();
    expect(fn () => DB::transaction(fn () => FollowUpPage::query()->create([
        'dossier_id' => $first->dossier_id, 'person_id' => $first->person_id, 'part' => 'centre', 'month' => '2027-02-01',
    ])))->toThrow(QueryException::class);
});

it('allows the same month for another part and refuses an unknown part', function () {
    $first = fuPage();
    $company = fuPage(['dossier_id' => $first->dossier_id, 'person_id' => $first->person_id, 'part' => 'company']);
    expect($company->exists)->toBeTrue()
        ->and(fn () => DB::transaction(fn () => fuPage(['part' => 'other', 'month' => '2027-03-01'])))->toThrow(QueryException::class);
});

it('keeps one placement page per period, dossier and person', function () {
    $first = fuPage(['part' => 'placement', 'month' => null, 'placement_period_id' => (string) Str::uuid()]);
    expect(fn () => DB::transaction(fn () => FollowUpPage::query()->create([
        'dossier_id' => $first->dossier_id, 'person_id' => $first->person_id, 'part' => 'placement', 'placement_period_id' => $first->placement_period_id,
    ])))->toThrow(QueryException::class);
});

it('refuses a duplicate evaluation and a bad level', function () {
    $insert = fn (array $row) => fn () => DB::transaction(fn () => FollowUpEvaluation::query()->create($row));
    $page = fuPage();
    $row = ['dossier_id' => $page->dossier_id, 'person_id' => $page->person_id, 'skill_key' => str_repeat('a', 64), 'side' => 'centre', 'level' => 'A'];
    FollowUpEvaluation::query()->create($row);

    expect($insert($row))->toThrow(QueryException::class)
        ->and($insert([...$row, 'skill_key' => str_repeat('b', 64), 'level' => 'X']))->toThrow(QueryException::class);
});

it('refuses a page whose month or period does not fit its part', function () {
    expect(fn () => DB::transaction(fn () => fuPage(['month' => null])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => fuPage(['part' => 'placement', 'month' => null])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => fuPage(['placement_period_id' => (string) Str::uuid()])))->toThrow(QueryException::class);
});

it('keeps one placement evaluation per period', function () {
    $page = fuPage();
    $period = (string) Str::uuid();
    $row = ['dossier_id' => $page->dossier_id, 'person_id' => $page->person_id, 'skill_key' => str_repeat('c', 64), 'side' => 'placement', 'level' => 'ECA', 'placement_period_id' => $period];
    FollowUpEvaluation::query()->create($row);
    $other = FollowUpEvaluation::query()->create([...$row, 'placement_period_id' => (string) Str::uuid()]);

    expect($other->exists)->toBeTrue()
        ->and(fn () => DB::transaction(fn () => FollowUpEvaluation::query()->create($row)))->toThrow(QueryException::class);
});
