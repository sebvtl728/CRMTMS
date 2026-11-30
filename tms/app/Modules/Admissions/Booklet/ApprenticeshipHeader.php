<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\Admission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What the apprenticeship booklet PDF (rendered by the follow-up booklet,
 * Sessions CompanyPdf) takes from the candidature of an apprentice: cover,
 * partners (apprentice, legal representative, employer, tutor, OPCO),
 * contract, training and its modules with the exemptions, planning, the
 * organisme's team, director's note and annexes (Administration › Livret
 * d'apprentissage). The follow-up booklet adds the monthly pages, the grid
 * and the visits. Null when the dossier has no candidature of this person
 * with an alternance contract.
 */
final class ApprenticeshipHeader
{
    public function __construct(
        private readonly CompanyBranding $branding,
        private readonly Fiches $fiches,
        private readonly Trainings $trainings,
    ) {}

    public static function fileName(Candidature $candidature): string
    {
        return 'livret-apprentissage-'.Str::slug($candidature->number).'.pdf';
    }

    /**
     * @return array{file_name: string, data: array<string, mixed>, annexes: list<string>}|null
     */
    public function for(string $dossierId, string $personId): ?array
    {
        if (! Str::isUuid($dossierId) || ! Str::isUuid($personId)) {
            return null;
        }
        $candidature = Candidature::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->orderByDesc('created_at')->first();
        $contract = $candidature === null ? null : AlternanceContract::query()->where('candidature_id', $candidature->id)->first();
        if ($candidature === null || $contract === null) {
            return null;
        }
        $settings = BookletSettings::all();
        $annexes = array_values(array_filter(array_map(
            fn (array $a) => Storage::disk(TenantStorage::DISK)->get(BookletSettings::annexPath($a['id'])),
            $settings['annexes'],
        ), fn ($bytes) => is_string($bytes) && str_starts_with($bytes, '%PDF-')));

        return ['file_name' => self::fileName($candidature), 'data' => $this->data($candidature, $contract, $settings), 'annexes' => $annexes];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function data(Candidature $candidature, AlternanceContract $contract, array $settings): array
    {
        $person = $this->fiches->contactCard('person', $candidature->person_id);
        $employer = $this->fiches->contactCard('organisation', $contract->employer_organisation_id);
        $tutor = $contract->tutor_person_id === null ? null : $this->fiches->contactCard('person', $contract->tutor_person_id);
        $opco = $contract->opco_organisation_id === null ? null : $this->fiches->contactCard('organisation', $contract->opco_organisation_id);
        $training = $candidature->training_id === null ? null : $this->trainings->find($candidature->training_id);
        $modules = $candidature->training_id === null ? [] : $this->trainings->modules($candidature->training_id);
        $dispensed = $candidature->dispensed_module_ids ?? [];
        $schedule = $candidature->dossier_id === null ? null : Admission::booklet($candidature->dossier_id, $candidature->person_id);
        $company = Brand::company();
        $legal = is_array($candidature->legal_representative) ? $candidature->legal_representative : [];

        return [
            'company' => $company === null ? null : [
                'name' => $company->name,
                'logo' => $this->branding->logoDataUri($company),
                'address' => trim(implode(' ', array_filter([$company->address_line1, $company->address_line2, $company->address_postal_code, $company->address_city]))),
                'phone' => $company->phone,
                'email' => $company->email,
                'siret' => $company->siret,
                'nda' => $company->nda_number,
            ],
            'apprentice' => [
                'name' => trim(($person['first_name'] ?? '').' '.mb_strtoupper((string) ($person['last_name'] ?? ''))) ?: 'Apprenti',
                'first_name' => $person['first_name'] ?? null,
                'last_name' => $person['last_name'] === null ? null : mb_strtoupper((string) $person['last_name']),
                'birth_date' => self::day($person['birth_date'] ?? null),
                'address' => $person['address'] ?? null,
                'phone' => $person['phone'] ?? null,
                'email' => $person['email'] ?? null,
            ],
            'legal' => array_filter([
                'last_name' => $legal['last_name'] ?? null,
                'first_name' => $legal['first_name'] ?? null,
                'relationship' => $legal['relationship'] ?? null,
                'phone' => $legal['phone'] ?? null,
                'email' => $legal['email'] ?? null,
            ]),
            'contract' => [
                'type' => $contract->contract_type->label(),
                'starts_on' => $contract->starts_on->format('d/m/Y'),
                'ends_on' => $contract->ends_on->format('d/m/Y'),
            ],
            'employer' => $employer,
            'tutor' => $tutor,
            'opco' => $opco['label'] ?? null,
            'training' => [
                'title' => $training->title ?? 'Formation à préciser',
                'rncp_code' => $training?->rncp_code,
            ],
            'modules' => array_map(fn (array $m) => [
                'title' => $m['title'],
                'hours' => self::hours($m['duration_hours']),
                'dispensed' => in_array($m['id'], $dispensed, true),
            ], $modules),
            'schedule' => $schedule === null ? null : [
                'session' => $schedule['session'],
                'centre_hours' => self::hours((string) round($schedule['centre_minutes'] / 60, 2)),
                'teachers' => $schedule['teachers'],
                'placements' => array_map(fn (array $p) => [...$p, 'from' => self::day($p['from']), 'to' => self::day($p['to'])], $schedule['placements']),
            ],
            'team' => $settings['team'],
            'director_note' => $settings['director_note'],
        ];
    }

    private static function day(?string $date): ?string
    {
        return $date === null ? null : CarbonImmutable::parse($date)->format('d/m/Y');
    }

    /** « 12 », « 7,5 » hours. */
    private static function hours(?string $hours): ?string
    {
        if ($hours === null || $hours === '') {
            return null;
        }

        return rtrim(rtrim(number_format((float) $hours, 2, ',', ' '), '0'), ',');
    }
}
