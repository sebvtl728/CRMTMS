<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;
use Illuminate\Mail\Mailable;

/**
 * The e-mails of the follow-up booklet links (plain text), and their
 * templates (Administration › Modèles d'e-mails): the placement link of the
 * trainee, of the tutor, and the signing code; the monthly company link of
 * the apprentice, of the tutor, of the legal representative of a minor,
 * and its code (the keys booklet_* of the apprenticeship booklet, kept: the
 * organismes' own versions still serve).
 */
class FollowUpMail extends Mailable
{
    public const PLACEMENT_TRAINEE = 'placement_booklet_trainee';

    public const PLACEMENT_TUTOR = 'placement_booklet_tutor';

    public const PLACEMENT_CODE = 'placement_booklet_code';

    public const COMPANY_TRAINEE = 'booklet_apprentice';

    public const COMPANY_TUTOR = 'booklet_tutor';

    public const COMPANY_CODE = 'booklet_code';

    public const COMPANY_LEGAL = 'booklet_legal';

    /** @param array{name: string, content: string}|null $pdf */
    public function __construct(public readonly string $mailSubject, public readonly string $text, public readonly ?array $pdf = null) {}

    public function build(): self
    {
        $mail = $this->subject($this->mailSubject)->text('mail.plain-text', ['text' => $this->text]);

        return $this->pdf === null ? $mail : $mail->attachData($this->pdf['content'], $this->pdf['name'], ['mime' => 'application/pdf']);
    }

    public static function registerTemplates(): void
    {
        $variables = [
            'prenom' => ['prénom du destinataire', 'Paul'],
            'nom' => ['nom du destinataire', 'Martin'],
            'stagiaire' => ['prénom et nom du stagiaire', 'Léa Durand'],
            'stage' => ['intitulé du stage', 'Stage en entreprise'],
            'entreprise' => ["entreprise d'accueil", 'Hôtel du Parc'],
            'du' => ['premier jour du stage', '21/09/2026'],
            'au' => ['dernier jour du stage', '25/09/2026'],
            'formation' => ['session de formation', 'Employé polyvalent en restauration (S-2026-0001)'],
            'lien' => ['lien personnel du livret de stage', 'https://tms.exemple.fr/'.FollowUpLinks::PUBLIC_PATH.'/…'],
            'date_limite' => ['dernier jour du lien', '25/10/2026'],
            'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
        ];
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::PLACEMENT_TRAINEE,
            label: 'Livret de stage : bilan du stage (stagiaire)',
            description: 'Envoyé au stagiaire à la fin de son stage pour décrire ses activités et signer son livret de stage ; {lien} est obligatoire.',
            subject: 'Votre livret de stage : stage du {du} au {au}',
            body: "Bonjour {prenom},\n\nVotre stage « {stage} » chez {entreprise}, du {du} au {au}, se termine. Décrivez dans votre livret de stage les activités que vous avez menées, puis signez-le. Un code vous sera envoyé par e-mail pour signer.\n\nVotre lien personnel, valable jusqu'au {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: $variables,
            required: ['lien'],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::PLACEMENT_TUTOR,
            label: 'Livret de stage : appréciation du tuteur',
            description: 'Envoyé au tuteur dès la signature du stagiaire, pour son appréciation, l\'évaluation des compétences et sa signature ; {lien} est obligatoire.',
            subject: 'Livret de stage de {stagiaire} : votre appréciation',
            body: "Bonjour {prenom},\n\n{stagiaire} a effectué son stage « {stage} » chez {entreprise}, du {du} au {au} (formation « {formation} »). Son livret de stage attend votre appréciation, votre évaluation des compétences et votre signature. Un code vous sera envoyé par e-mail pour signer.\n\nVotre lien personnel, valable jusqu'au {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: $variables,
            required: ['lien'],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::PLACEMENT_CODE,
            label: 'Livret de stage : code de signature',
            description: 'Le code à 6 chiffres qui valide la signature du livret de stage ; {code} est obligatoire.',
            subject: 'Votre code : {code}',
            body: "Bonjour,\n\nVotre code pour signer le livret de stage : {code}\nIl est valable 10 minutes.\n\nSi vous n'avez rien demandé, ignorez ce message.\n\n{organisme}",
            variables: [
                'code' => ['code à 6 chiffres', '123456'],
                'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
            ],
            required: ['code'],
        ));
        self::registerCompanyTemplates();
    }

    private static function registerCompanyTemplates(): void
    {
        $variables = [
            'prenom' => ['prénom du destinataire', 'Paul'],
            'nom' => ['nom du destinataire', 'Martin'],
            'mois' => ['mois du suivi', 'janvier 2027'],
            'apprenti' => ["prénom et nom de l'apprenti", 'Léa Durand'],
            'entreprise' => ["entreprise d'accueil", 'Hôtel du Parc'],
            'formation' => ['formation suivie', 'Employé polyvalent en restauration'],
            'lien' => ['lien personnel du suivi du mois', 'https://tms.exemple.fr/'.FollowUpLinks::COMPANY_PATH.'/…'],
            'date_limite' => ['dernier jour du lien', '28/02/2027'],
            'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
        ];
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::COMPANY_TRAINEE,
            label: 'Livret d\'apprentissage : suivi du mois (apprenti)',
            description: 'Envoyé à l\'apprenti pour remplir et signer sa page de suivi du mois ; {lien} est obligatoire.',
            subject: 'Votre livret d\'apprentissage : suivi de {mois}',
            body: "Bonjour {prenom},\n\nRemplissez votre page de suivi de {mois} dans votre livret d'apprentissage (travaux effectués chaque semaine), puis signez-la. Un code vous sera envoyé par e-mail pour signer.\n\nVotre lien personnel, valable jusqu'au {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: $variables,
            required: ['lien'],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::COMPANY_TUTOR,
            label: 'Livret d\'apprentissage : suivi du mois (tuteur)',
            description: 'Envoyé au tuteur pour ses observations, la grille entreprise et sa signature du mois ; {lien} est obligatoire.',
            subject: 'Livret d\'apprentissage de {apprenti} : suivi de {mois}',
            body: "Bonjour {prenom},\n\nLa page de suivi de {mois} de {apprenti} (formation « {formation} ») attend vos observations, votre évaluation des compétences en entreprise et votre signature. Un code vous sera envoyé par e-mail pour signer.\n\nVotre lien personnel, valable jusqu'au {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: $variables,
            required: ['lien'],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::COMPANY_LEGAL,
            label: 'Livret d\'apprentissage : suivi du mois (représentant légal)',
            description: 'Envoyé au représentant légal d\'un apprenti mineur, après la signature de l\'apprenti, pour lire et signer la page du mois ; {lien} est obligatoire.',
            subject: 'Livret d\'apprentissage de {apprenti} : suivi de {mois}',
            body: "Bonjour {prenom},\n\n{apprenti} a rempli et signé sa page de suivi de {mois} dans son livret d'apprentissage (formation « {formation} », entreprise {entreprise}). Comme représentant légal, lisez-la puis signez-la. Un code vous sera envoyé par e-mail pour signer.\n\nVotre lien personnel, valable jusqu'au {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: $variables,
            required: ['lien'],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::COMPANY_CODE,
            label: 'Livret d\'apprentissage : code de signature',
            description: 'Le code à 6 chiffres qui valide la signature d\'une page du livret ; {code} est obligatoire.',
            subject: 'Votre code : {code}',
            body: "Bonjour,\n\nVotre code pour signer le livret d'apprentissage : {code}\nIl est valable 10 minutes.\n\nSi vous n'avez rien demandé, ignorez ce message.\n\n{organisme}",
            variables: [
                'code' => ['code à 6 chiffres', '123456'],
                'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
            ],
            required: ['code'],
        ));
    }
}
