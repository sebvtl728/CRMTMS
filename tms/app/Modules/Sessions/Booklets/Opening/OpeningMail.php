<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Core\Mail\MailTemplateDefinition;
use App\Modules\Core\Mail\MailTemplateRegistry;
use App\Modules\Core\Tenancy\TenantUrl;

/** The e-mails of the opening of the booklet: the signer's link (the reminders too), his code, his copy. */
final class OpeningMail
{
    public const LINK = 'booklet_opening';

    public const CODE = 'booklet_opening_code';

    public const COPY = 'booklet_opening_copy';

    /** The public page: livret-ouverture/{token}. */
    public const PUBLIC_PATH = 'livret-ouverture';

    public static function url(string $token): string
    {
        return TenantUrl::route('booklet-opening.public.show', $token);
    }

    public static function registerTemplates(): void
    {
        $common = [
            'destinataire' => ['prénom et nom du signataire', 'Paul MARTIN'],
            'role' => ['à quel titre il signe', "maître d'apprentissage"],
            'apprenti' => ["prénom et nom de l'apprenti", 'Léa Durand'],
            'entreprise' => ["entreprise d'accueil", 'Hôtel du Parc'],
            'formation' => ['formation suivie', 'Commis de cuisine'],
            'organisme' => ["nom de l'organisme", 'CAP FORMATION'],
        ];
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::LINK,
            label: 'Livret d\'apprentissage : ouverture à signer',
            description: 'Envoyé à chaque signataire de l\'ouverture du livret (apprenti, représentant légal, maître d\'apprentissage, entreprise), et pour les relances ; {lien} est obligatoire.',
            subject: 'Livret d\'apprentissage de {apprenti} : à lire et à signer',
            body: "Bonjour {destinataire},\n\nLe livret d'apprentissage de {apprenti} (formation « {formation} », entreprise {entreprise}) est prêt. Vérifiez vos informations, lisez les documents qui vous concernent, puis signez-les en ligne : rien à imprimer. Vous signez en tant que : {role}. Un code vous sera envoyé par e-mail pour signer.\n\nVotre lien personnel, valable jusqu'au {date_limite} :\n{lien}\n\nCordialement,\n{organisme}",
            variables: [...$common, 'lien' => ['lien personnel du signataire', 'https://tms.exemple.fr/'.self::PUBLIC_PATH.'/…'], 'date_limite' => ['dernier jour du lien', '28/02/2027']],
            required: ['lien'],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::COPY,
            label: 'Livret d\'apprentissage : copie de l\'ouverture signée',
            description: 'Envoyé à chaque signataire, avec le PDF signé en pièce jointe, quand le centre a visé l\'ouverture.',
            subject: 'Livret d\'apprentissage de {apprenti} : votre copie signée',
            body: "Bonjour {destinataire},\n\nTout le monde a signé l'ouverture du livret d'apprentissage de {apprenti} (formation « {formation} », entreprise {entreprise}). Vous trouverez votre copie en pièce jointe.\n\nCordialement,\n{organisme}",
            variables: $common,
            required: [],
        ));
        MailTemplateRegistry::register(new MailTemplateDefinition(
            key: self::CODE,
            label: 'Livret d\'apprentissage : code de signature de l\'ouverture',
            description: 'Le code à 6 chiffres qui valide la signature de l\'ouverture du livret ; {code} est obligatoire.',
            subject: 'Votre code : {code}',
            body: "Bonjour,\n\nVotre code pour signer l'ouverture du livret d'apprentissage : {code}\nIl est valable 10 minutes.\n\nSi vous n'avez rien demandé, ignorez ce message.\n\n{organisme}",
            variables: ['code' => ['code à 6 chiffres', '123456'], 'organisme' => ["nom de l'organisme", 'CAP FORMATION']],
            required: ['code'],
        ));
    }
}
