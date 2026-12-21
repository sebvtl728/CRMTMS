<?php

namespace App\Modules\Sessions\Booklets\Templates;

/**
 * Whom a booklet is for, chosen when its template is created and never
 * changed: the apprentice of an alternance contract (centre and company), or
 * a trainee of the continuing training (centre only). It decides the parts
 * filled by the application, who may sign and the fields of the texts.
 */
enum BookletKind: string
{
    case Alternance = 'alternance';
    case Centre = 'centre';

    public function label(): string
    {
        return match ($this) {
            self::Alternance => 'Alternance (centre et entreprise)',
            self::Centre => 'Formation continue (centre)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Alternance => 'Pour l\'alternant d\'un contrat : parties du centre et de l\'entreprise, signatures de l\'apprenti, du maître d\'apprentissage et de l\'entreprise.',
            self::Centre => 'Pour les stagiaires des formations à « Livret de suivi (centre) » : parties du centre, signature du stagiaire.',
        };
    }

    /** The name of the default template. */
    public function defaultName(): string
    {
        return match ($this) {
            self::Alternance => 'Livret d\'apprentissage',
            self::Centre => 'Livret de suivi',
        };
    }

    /** The title of the cover when the template gives none. */
    public function coverTitle(): string
    {
        return $this->defaultName();
    }

    /** « livret d'apprentissage », « livret de suivi »: inside a sentence. */
    public function booklet(): string
    {
        return mb_lcfirst($this->defaultName());
    }

    /** @return array<string, string> the parts filled by the application => default title */
    public function filled(): array
    {
        return match ($this) {
            self::Alternance => [
                'partners' => 'Présentation des partenaires de la formation',
                'team' => 'Équipe pédagogique',
                'pathway' => 'Proposition de parcours individualisé de formation',
                'planning' => 'Planning prévisionnel d\'alternance',
                'months' => 'Suivi de l\'alternance',
                'grid' => 'Grilles d\'évaluation',
                'visits' => 'Suivis en entreprise et accompagnements',
            ],
            self::Centre => [
                'partners' => 'Présentation des partenaires de la formation',
                'team' => 'Équipe pédagogique',
                'pathway' => 'Parcours de formation',
                'months' => 'Suivi mensuel',
                'grid' => 'Grille de compétences',
            ],
        };
    }

    /** @return array<string, string> the parts filled by the application => what they print, for the editor */
    public function filledDescriptions(): array
    {
        return match ($this) {
            self::Alternance => [
                'partners' => 'L\'apprenti, son représentant légal s\'il en a un, l\'employeur et le maître d\'apprentissage, le centre de formation : repris du contrat.',
                'team' => 'L\'équipe pédagogique saisie dans ce modèle (rôle, nom, téléphone, e-mail), puis les formateurs et leurs domaines.',
                'pathway' => 'Les modules de la formation avec leur durée, et ceux dont l\'apprenti est dispensé.',
                'planning' => 'Mois par mois, le temps au centre et en entreprise, puis les périodes en entreprise.',
                'months' => 'Un tableau par mois : les travaux en centre et en entreprise, les observations du formateur et du tuteur, puis les signatures.',
                'grid' => 'La grille de compétences de la formation, évaluée au centre et en entreprise.',
                'visits' => 'Les visites en entreprise : date, points abordés et signatures du formateur, du tuteur et de l\'apprenti.',
            ],
            self::Centre => [
                'partners' => 'Le stagiaire et ses coordonnées, son représentant légal s\'il en a un, l\'entreprise du dossier s\'il y en a une, le centre de formation.',
                'team' => 'L\'équipe pédagogique saisie dans ce modèle (rôle, nom, téléphone, e-mail).',
                'pathway' => 'La session suivie, ses dates et ses heures prévues, puis ses modules avec leur durée, et ceux dont le stagiaire est dispensé.',
                'months' => 'Un tableau par mois : les séances suivies, le travail réalisé et l\'observation du formateur, puis les signatures.',
                'grid' => 'La grille de compétences de la formation, évaluée au centre.',
            ],
        };
    }

    /** @return array<string, string> who may approve a part at the opening, in the order shown => label */
    public function signers(): array
    {
        return match ($this) {
            self::Alternance => ['trainee' => 'Apprenti', 'legal' => 'Représentant légal', 'tutor' => 'Maître d\'apprentissage', 'employer' => 'Entreprise'],
            self::Centre => ['trainee' => 'Stagiaire', 'legal' => 'Représentant légal'],
        };
    }

    /** @return array<string, string> field of the texts => what it prints */
    public function fields(): array
    {
        return match ($this) {
            self::Alternance => [
                'apprenti' => 'prénom et nom de l\'apprenti',
                'entreprise' => 'nom de l\'entreprise',
                'tuteur' => 'maître d\'apprentissage',
                'representant_legal' => 'représentant légal',
                'formation' => 'titre de la formation',
                'debut' => 'début du contrat',
                'fin' => 'fin du contrat',
                'organisme' => 'nom du centre de formation',
            ],
            self::Centre => [
                'stagiaire' => 'prénom et nom du stagiaire',
                'representant_legal' => 'représentant légal',
                'formation' => 'titre de la formation',
                'debut' => 'début de sa session',
                'fin' => 'fin de sa session',
                'entreprise' => 'entreprise du dossier, s\'il y en a une',
                'organisme' => 'nom du centre de formation',
            ],
        };
    }

    /** @return array<string, string> fields of the other kind => the same thing here */
    public function equivalents(): array
    {
        return match ($this) {
            self::Alternance => ['stagiaire' => 'apprenti'],
            self::Centre => ['apprenti' => 'stagiaire'],
        };
    }

    public function other(): self
    {
        return $this === self::Alternance ? self::Centre : self::Alternance;
    }
}
