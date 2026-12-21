<?php

namespace App\Modules\Admissions\Alternance;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureFile;
use App\Modules\Admissions\Candidatures\CandidatureFiles;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Core\Companies\PartnerLogos;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Public\Admission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The « Carte d'étudiant des métiers » of a candidature with an alternance
 * contract: the mentions of article D6222-44 of the Code du travail on two
 * faces, to cut and fold. Rendered on demand, never stored. The logo of the
 * ministry is the partner logo of the company named « … ministère … ».
 */
final class StudentCard
{
    public const NO_CONTRACT = 'Saisissez d\'abord le contrat d\'alternance : la carte en reprend les dates.';

    private const MINISTRY = 'ministère';

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly Fiches $fiches,
        private readonly CandidatureFiles $files,
        private readonly CompanyBranding $branding,
        private readonly PartnerLogos $logos,
    ) {}

    public static function fileName(Candidature $candidature): string
    {
        return 'carte-etudiant-metiers-'.Str::slug($candidature->number).'.pdf';
    }

    /**
     * What the card still misses; null without a contract (no card).
     *
     * @return array{missing: list<string>}|null
     */
    public function forPage(Candidature $candidature): ?array
    {
        $contract = self::contract($candidature);
        if ($contract === null) {
            return null;
        }
        $labels = [
            'photo' => 'la photo', 'last_name' => 'le nom', 'first_name' => 'le prénom', 'birth_date' => 'la date de naissance',
            'signature' => 'la signature du titulaire', 'centre' => 'le nom du centre', 'address' => 'l\'adresse du centre', 'phone' => 'le téléphone du centre',
            'director' => 'le nom de la direction du centre', 'centre_signature' => 'la signature du centre', 'ministry' => 'le logo du ministère',
        ];
        $card = $this->card($candidature, $contract);

        return ['missing' => array_values(array_filter($labels, fn (string $key) => blank($card[$key]), ARRAY_FILTER_USE_KEY))];
    }

    public function pdf(Candidature $candidature): string
    {
        $contract = self::contract($candidature) ?? throw new UserFacingHttpException(409, self::NO_CONTRACT);

        return $this->renderer->fromHtml(view('documents.student-card', ['card' => $this->card($candidature, $contract), 'number' => $candidature->number])->render());
    }

    public static function contract(Candidature $candidature): ?AlternanceContract
    {
        return AlternanceContract::query()->where('candidature_id', $candidature->id)->first();
    }

    /**
     * @return array<string, string|null>
     */
    private function card(Candidature $candidature, AlternanceContract $contract): array
    {
        $person = $this->fiches->contactCard('person', $candidature->person_id);
        $company = Brand::company();
        // The dates of the training: its session, else those of the contract.
        $session = ($candidature->dossier_id === null ? null : Admission::booklet($candidature->dossier_id, $candidature->person_id))
            ?? ($candidature->target_session_id === null ? null : Admission::session($candidature->target_session_id));
        $contractDates = [$contract->starts_on->toDateString(), $contract->ends_on->toDateString()];
        $training = [$session['starts_on'] ?? $contractDates[0], $session['ends_on'] ?? $contractDates[1]];

        return [
            'photo' => $this->files->imageDataUri($candidature, CandidatureFile::CARD_PHOTO),
            'last_name' => ($person['last_name'] ?? null) === null ? null : mb_strtoupper((string) $person['last_name']),
            'first_name' => $person['first_name'] ?? null,
            'birth_date' => ($person['birth_date'] ?? null) === null ? null : self::day($person['birth_date']),
            'training' => self::day($training[0]).' au '.self::day($training[1]),
            // Printed too when it differs from the training.
            'contract' => $training === $contractDates ? null : self::day($contractDates[0]).' au '.self::day($contractDates[1]),
            'signature' => $this->files->imageDataUri($candidature, CandidatureFile::CARD_SIGNATURE),
            'centre' => $company?->name,
            'address' => $company === null ? null : trim(implode(' ', array_filter([$company->address_line1, $company->address_line2]))),
            'city' => $company === null ? null : trim(implode(' ', array_filter([$company->address_postal_code, $company->address_city]))),
            'phone' => $company?->phone,
            'director' => $company?->training_director,
            'centre_signature' => $company === null ? null : $this->branding->signatureDataUri($company),
            'ministry' => $company === null ? null : $this->logos->named($company, self::MINISTRY),
        ];
    }

    private static function day(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d/m/Y');
    }
}
