<?php

use App\Modules\Admissions\Candidatures\CandidatureWriter;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Paris'));
});

function esItem(ReferenceList $list, int $skip = 0): ReferenceItem
{
    return ReferenceItem::query()->where('list', $list->value)->where('is_active', true)->orderBy('position')->skip($skip)->firstOrFail();
}

/** @return array<string, mixed> */
function esSituation(): array
{
    return [
        'france_travail_registered' => true, 'france_travail_registered_on' => '2026-06-01',
        'are_beneficiary' => true, 'rsa_beneficiary' => false, 'aah_beneficiary' => false, 'other_allowance_beneficiary' => false,
        'recent_school_leaver' => false,
        'last_class_id' => esItem(ReferenceList::RegionLastClass)->id, 'last_class_year' => 2018,
        'certification_id' => esItem(ReferenceList::RegionCertification)->id,
        'certification_level_id' => esItem(ReferenceList::RegionSchoolLevel, 2)->id, 'certification_year' => 2019,
        'last_job_title' => 'Commis de cuisine',
        'socio_category_id' => esItem(ReferenceList::RegionSocioCategory)->id,
        'contract_type_id' => esItem(ReferenceList::RegionContractType)->id,
        'contract_duration_id' => esItem(ReferenceList::RegionContractDuration)->id, 'contract_end_year' => 2025,
        'professional_domain_id' => esItem(ReferenceList::RegionProfessionalDomain)->id,
    ];
}

it('stores the situation at entry on the candidature, the keys sent only', function () {
    $c = adCandidature(['person_id' => adPerson()->id]);
    $writer = app(CandidatureWriter::class);

    $writer->update($c, esSituation(), admin());
    $fresh = $c->fresh();
    expect($fresh->france_travail_registered)->toBeTrue()
        ->and($fresh->france_travail_registered_on->toDateString())->toBe('2026-06-01')
        ->and($fresh->are_beneficiary)->toBeTrue()
        ->and($fresh->rsa_beneficiary)->toBeFalse()
        ->and($fresh->last_class_year)->toBe(2018)
        ->and($fresh->last_job_title)->toBe('Commis de cuisine')
        ->and($fresh->professional_domain_id)->toBe(esSituation()['professional_domain_id']);

    // Another key only: the situation is kept; « Oui »/« Non » arrive as 1/0 from the page.
    $writer->update($fresh, ['rsa_beneficiary' => '1', 'last_job_title' => '  '], admin());
    expect($c->fresh()->are_beneficiary)->toBeTrue()
        ->and($c->fresh()->rsa_beneficiary)->toBeTrue()
        ->and($c->fresh()->last_job_title)->toBeNull();

    // The personal values are journaled without value.
    $log = AuditLog::query()->where('auditable_id', $c->id)->latest('id')->firstOrFail();
    expect(json_encode($log->new_values))->not->toContain('Commis');
});

it('refuses a value of another list, an implausible year and a future registration', function () {
    $c = adCandidature(['person_id' => adPerson()->id]);
    $writer = app(CandidatureWriter::class);
    $fails = function (array $data, string $key) use ($writer, $c): void {
        try {
            $writer->update($c, $data, admin());
            test()->fail('ValidationException attendue');
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey($key);
        }
    };

    $fails(['last_class_id' => esItem(ReferenceList::RegionCertification)->id], 'last_class_id');
    $fails(['certification_year' => 1850], 'certification_year');
    $fails(['last_class_year' => 2027], 'last_class_year');
    $fails(['france_travail_registered_on' => '2026-12-15'], 'france_travail_registered_on');
    $fails(['are_beneficiary' => 'peut-être'], 'are_beneficiary');
    $fails(['last_job_title' => str_repeat('a', 256)], 'last_job_title');
});

it('keeps a Région value in use by a candidature', function () {
    $item = esItem(ReferenceList::RegionProfessionalDomain);
    adCandidature(['person_id' => adPerson()->id, 'professional_domain_id' => $item->id]);

    expect(ReferenceUsage::isInUse($item))->toBeTrue();
});

it('shows and edits the situation on the candidature page, with the active Région values', function () {
    $c = adCandidature(['person_id' => adPerson()->id, ...esSituation()]);

    $this->actingAs(admin(twoFactor: true))->get("/admissions/candidatures/{$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('candidature.situation.france_travail_registered', true)
        ->where('candidature.situation.france_travail_registered_on', '2026-06-01')
        ->where('candidature.situation.last_job_title', 'Commis de cuisine')
        ->where('candidature.situation.contract_end_year', 2025)
        ->has('options.region.region_last_class')
        ->has('options.region.region_professional_domain')
        ->where('options.region.region_school_level.2.value', esSituation()['certification_level_id']));

    $this->put("/admissions/candidatures/{$c->id}", ['last_job_title' => 'Chef de partie', 'aah_beneficiary' => null])->assertRedirect();
    expect($c->fresh()->last_job_title)->toBe('Chef de partie')
        ->and($c->fresh()->aah_beneficiary)->toBeNull();
});
