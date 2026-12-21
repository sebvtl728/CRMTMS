<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Catalogue\Trainings;
use App\Modules\Sessions\Booklets\BookletSubject;
use App\Modules\Sessions\Booklets\CentrePdf;
use App\Modules\Sessions\Booklets\CompanyPdf;
use App\Modules\Sessions\Booklets\FollowUpPage;

/**
 * The PDF of a template with a made-up apprentice or trainee: what the booklet will look
 * like, before any contract or enrolment. The organisme and the training are the real ones.
 */
final class TemplatePreview
{
    public function __construct(
        private readonly CompanyPdf $pdf,
        private readonly BookletTemplates $templates,
        private readonly Trainings $trainings,
        private readonly CentrePdf $centre,
        private readonly BookletSubject $subject,
    ) {}

    public function pdf(BookletTemplate $template): string
    {
        $trainingId = $this->templates->trainingIds($template)[0] ?? null;

        $content = BookletTemplates::content($template);

        return $template->kind === BookletKind::Centre ? $this->centre->assemble($this->trainee($trainingId), $content)
            : $this->pdf->assemble($this->sample($trainingId), $content);
    }

    /** @return array<string, mixed> */
    private function sample(?string $trainingId): array
    {
        $training = $trainingId === null ? null : $this->trainings->find($trainingId);
        $modules = $trainingId === null ? [] : $this->trainings->modules($trainingId);
        $unsigned = ['status' => 'none', 'drawing' => null, 'at' => null, 'name' => null];
        $page = ['entries' => [], 'observations' => [], 'apprentice' => $unsigned, 'tutor' => $unsigned, 'legal' => null, 'visa' => null];

        return [
            'company' => $this->subject->organisation(),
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

    /** @return array<string, mixed> what CentrePdf::data() gives for a trainee */
    private function trainee(?string $trainingId): array
    {
        $sample = $this->sample($trainingId);

        return [
            'header' => [...$sample, 'contract' => ['type' => null, 'starts_on' => '01/09/2027', 'ends_on' => '31/01/2028'], 'tutor' => null],
            'dossier_number' => null,
            'trainee' => 'Camille EXEMPLE',
            'sessions' => [['label' => $sample['training']['title'], 'dates' => '01/09/2027 au 31/01/2028']],
            'teachers' => [],
            'partners' => [
                'trainee' => ['Nom' => 'EXEMPLE', 'Prénom' => 'Camille', 'Né(e) le' => '01/02/2008', 'Adresse' => $sample['apprentice']['address'],
                    'Téléphone' => $sample['apprentice']['phone'], 'E-mail' => $sample['apprentice']['email']],
                'legal' => ['Nom' => 'Dominique EXEMPLE', 'E-mail' => null],
                'employer' => ['Raison sociale' => 'Entreprise Exemple', 'Activité principale' => null, 'Adresse' => $sample['employer']['address'], 'Téléphone' => null, 'E-mail' => null],
                'centre' => $sample['company'] === null ? null : ['Raison sociale' => $sample['company']['name'], 'Adresse' => $sample['company']['address'] ?: null,
                    'Téléphone' => $sample['company']['phone'], 'E-mail' => $sample['company']['email']],
            ],
            'pathway' => [['label' => $sample['training']['title'], 'dates' => '01/09/2027 au 31/01/2028', 'hours' => '350 h',
                'modules' => array_map(fn (array $m) => ['title' => $m['title'], 'hours' => null, 'dispensed' => false], $sample['modules'])]],
            'months' => [['label' => 'Septembre 2027', 'hours' => '70 h', 'journal' => ['rows' => [], 'added' => []], 'entries' => [],
                'page' => ['observations' => [], 'visa' => null],
                'trainee_signed_at' => null, 'trainee_paper' => false, 'trainee_on_site' => false, 'trainee_drawing' => null]],
            'grid' => ['types' => $sample['grid']],
        ];
    }
}
