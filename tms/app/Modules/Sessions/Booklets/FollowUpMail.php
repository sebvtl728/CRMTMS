<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;
use Illuminate\Mail\Mailable;

/**
 * The e-mails of the follow-up booklet links (plain text), and their
 * templates (Administration › Modèles d'e-mails): the placement link of the
 * trainee, of the tutor, and the signing code.
 */
class FollowUpMail extends Mailable
{
    public const PLACEMENT_TRAINEE = 'placement_booklet_trainee';

    public const PLACEMENT_TUTOR = 'placement_booklet_tutor';

    public const PLACEMENT_CODE = 'placement_booklet_code';

    public function __construct(public readonly string $mailSubject, public readonly string $text) {}

    public function build(): self
    {
        return $this->subject($this->mailSubject)->text('mail.plain-text', ['text' => $this->text]);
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
    }
}
