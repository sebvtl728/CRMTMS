<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Companies\Brand;
use App\Modules\Core\Companies\CompanyBranding;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpPage;

/**
 * The PDF of a template with a made-up apprentice: what the booklet will look
 * like, before any contract. The organisme and the training are the real ones.
 */
final class TemplatePreview
{
    public function __construct(
        private readonly CompanyPdf $pdf,
        private readonly BookletTemplates $templates,
        private readonly Trainings $trainings,
        private readonly CompanyBranding $branding,
    ) {}

    public function pdf(BookletTemplate $template): string
    {
        $trainingId = $this->templates->trainingIds($template)[0] ?? null;

        return $this->pdf->assemble($this->sample($trainingId), BookletTemplates::content($template));
    }

    /** @return array<string, mixed> */
    private function sample(?string $trainingId): array
    {
        $training = $trainingId === null ? null : $this->trainings->find($trainingId);
        $modules = $trainingId === null ? [] : $this->trainings->modules($trainingId);
        $company = Brand::company();
        $unsigned = ['status' => 'none', 'drawing' => null, 'at' => null, 'name' => null];
        $page = ['entries' => [], 'observations' => [], 'apprentice' => $unsigned, 'tutor' => $unsigned, 'legal' => null, 'visa' => null];

        return [
            'company' => $company === null ? null : [
                'name' => $company->name,
                'logo' => $this->branding->logoDataUri($company),
                'address' => trim(implode(' ', array_filter([$company->address_line1, $company->address_line2, $company->address_postal_code, $company->address_city]))),
                'phone' => $company->phone, 'email' => $company->email, 'siret' => $company->siret, 'nda' => $company->nda_number,
            ],
            'apprentice' => ['name' => 'Camille EXEMPLE', 'first_name' => 'Camille', 'last_name' => 'EXEMPLE', 'birth_date' => '01/02/2008',
                'address' => '1 rue de l\'Exemple 75000 Paris', 'phone' => '01 00 00 00 00', 'email' => 'camille@exemple.fr'],
            'legal' => ['last_name' => 'EXEMPLE', 'first_name' => 'Dominique', 'relationship' => 'Parent', 'phone' => null, 'email' => null],
            'contract' => ['type' => 'Contrat d\'apprentissage', 'starts_on' => '01/09/2027', 'ends_on' => '31/08/2028'],
            'employer' => ['label' => 'Entreprise Exemple', 'address' => '2 rue de l\'Exemple 75000 Paris', 'sector' => null, 'phone' => null, 'email' => null],
            'tutor' => ['label' => 'Alex MODÈLE', 'phone' => null, 'email' => null],
            'opco' => null,
            'training' => ['title' => $training->title ?? 'Formation exemple', 'rncp_code' => $training?->rncp_code],
            'modules' => array_map(fn (array $m) => ['title' => $m['title'], 'family' => $m['family'], 'hours' => null, 'dispensed' => false], $modules),
            'schedule' => null,
            'grid' => [['title' => 'Activité exemple', 'competences' => [['title' => 'Compétence exemple', 'skills' => [
                ['title' => 'Savoir-faire exemple', 'centre' => 'A', 'company' => 'ECA'],
            ]]]]],
            'visits' => [],
            'months' => [['label' => 'septembre 2027', 'places' => [FollowUpPage::COMPANY], 'centre_hours' => null, 'pages' => [FollowUpPage::COMPANY => $page]]],
        ];
    }
}
