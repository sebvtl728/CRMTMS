<?php

namespace App\Modules\Core\Access;

/**
 * The five modules of the « Rôles et droits » screen and of the sidebar:
 * every right belongs to one (Permissions::screenModule), and a role sees a
 * module's section as soon as it holds one of its rights.
 */
enum ScreenModule: string
{
    case Crm = 'crm';
    case Formations = 'formations';
    case Finances = 'finances';
    case Qualite = 'qualite';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Crm => 'CRM',
            self::Formations => 'Formations',
            self::Finances => 'Finances',
            self::Qualite => 'Qualité',
            self::Admin => 'Admin',
        };
    }

    /**
     * Order of the groups (sub-headings) of the module on the screen; a
     * group not listed comes last.
     *
     * @return list<string>
     */
    public function groupOrder(): array
    {
        return match ($this) {
            self::Crm => ['Entreprises et personnes', 'Opportunités', 'Devis', 'Actions et agenda', "Chiffre d'affaires", 'Partenaires', 'Tableaux de bord', 'Imports, exports', 'Réglages du CRM'],
            self::Formations => ['Catalogue', 'Candidats', 'Infos collectives', 'Données sensibles des candidats', 'Sessions et inscriptions', 'Dossiers', 'Planning et présences', 'Formateurs et salles', 'Livrets', 'Documents', 'Réglages des formations'],
            self::Finances => ['Factures', 'Règlements et financeurs', 'Marchés publics', 'Réglages de facturation et des marchés'],
            self::Qualite => ['Qualiopi', 'Questionnaires', 'RGPD'],
            self::Admin => array_keys(Permissions::CORE_GROUPS),
        };
    }
}
