<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;

/** The editable e-mail that carries the link to « Ma documentation » (« Modèles d'e-mails »). */
final class GuideMailTemplate
{
    public const KEY = 'user_guide';

    public static function register(): void
    {
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::KEY,
            label: 'Lien vers la documentation',
            description: 'Envoyé depuis Administration › Documentation ; {lien} est obligatoire.',
            subject: 'Votre documentation Octopus-ERP',
            body: "Bonjour {destinataire},\n\nVotre documentation d'utilisation d'Octopus-ERP est prête : elle décrit ce que votre rôle ({role}) vous permet de faire.\n\nOuvrez-la avec ce lien (connexion requise) :\n{lien}\n\nCordialement,\n{organisme}",
            variables: [
                'destinataire' => ['nom du destinataire', 'Claire Martin'],
                'role' => ['rôle du destinataire', 'Chargé de relations'],
                'lien' => ['lien vers la documentation', 'https://tms.example/aide'],
                'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
            ],
            required: ['lien'],
        ));
    }
}
