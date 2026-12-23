<?php

namespace App\Modules\Core\References;

/**
 * The reference lists an organisme can configure. The lists themselves are a
 * fixed catalogue (modules depend on them); their VALUES are tenant data.
 */
enum ReferenceList: string
{
    case Das = 'das';
    case PipelineStage = 'pipeline_stage';
    case ActionType = 'action_type';
    case ActionResult = 'action_result';
    case ContactOrigin = 'contact_origin';
    case LossReason = 'loss_reason';
    case QuoteCancelReason = 'quote_cancel_reason';
    case EstablishmentType = 'establishment_type';
    case Sector = 'sector';
    case CompanySize = 'company_size';
    case Priority = 'priority';
    case FundingMode = 'funding_mode';
    case ProfessionalSituation = 'professional_situation';
    case LegalFormOrg = 'legal_form_org';
    case DecisionRole = 'decision_role';
    case FundingType = 'funding_type';
    case AbandonReason = 'abandon_reason';
    case CancelReason = 'cancel_reason';
    case BpfCategory = 'bpf_category';
    case EducationLevel = 'education_level';
    case TrainingModality = 'training_modality';
    case ModuleFamily = 'module_family';
    case CandidatureRefusalReason = 'candidature_refusal_reason';
    case PaymentMethod = 'payment_method';
    case OrganisationType = 'organisation_type';
    case ComplaintChannel = 'complaint_channel';
    case ImprovementSource = 'improvement_source';
    case CommitmentType = 'commitment_type';
    case CommitmentBillingMode = 'commitment_billing_mode';
    case PricingUnit = 'pricing_unit';
    case TenderStage = 'tender_stage';
    case TenderRole = 'tender_role';
    case TenderLotResult = 'tender_lot_result';
    case TenderDocumentType = 'tender_document_type';
    case ExitSituation = 'exit_situation';
    case PartnerUnit = 'partner_unit';
    // Closed lists of the Région trainee import (Marchés M6b): Région key in meta.region_key.
    case RegionStreetExtension = 'region_street_extension';
    case RegionStreetType = 'region_street_type';
    case RegionGeneralObjective = 'region_general_objective';
    case RegionProfessionalSituation = 'region_professional_situation';
    case RegionBoe = 'region_boe';
    case RegionSchoolLevel = 'region_school_level';
    case RegionLastClass = 'region_last_class';
    case RegionCertification = 'region_certification';
    case RegionSocioCategory = 'region_socio_category';
    case RegionContractType = 'region_contract_type';
    case RegionContractDuration = 'region_contract_duration';
    case RegionProfessionalDomain = 'region_professional_domain';
    case RegionPublicCategory = 'region_public_category';
    case RegionRemunerationType = 'region_remuneration_type';
    case RegionSocialProtection = 'region_social_protection';
    case RegionPrescriberType = 'region_prescriber_type';

    /** Theme of the list on the administration page (nine groups, Région last). */
    public function group(): string
    {
        return match ($this) {
            self::Das, self::PipelineStage, self::ActionType, self::ActionResult, self::ContactOrigin,
            self::LossReason, self::QuoteCancelReason, self::Priority, self::PartnerUnit => 'Commercial',
            self::EstablishmentType, self::Sector, self::CompanySize, self::LegalFormOrg, self::DecisionRole,
            self::OrganisationType, self::ProfessionalSituation, self::EducationLevel => 'Fiches CRM',
            self::FundingMode, self::FundingType, self::AbandonReason, self::CancelReason => 'Dossiers et financement',
            self::BpfCategory, self::TrainingModality, self::ModuleFamily, self::ExitSituation => 'Sessions et stagiaires',
            self::CandidatureRefusalReason => 'Candidatures et admissions',
            self::PaymentMethod => 'Facturation',
            self::CommitmentType, self::CommitmentBillingMode, self::PricingUnit, self::TenderStage,
            self::TenderRole, self::TenderLotResult, self::TenderDocumentType => "Marchés et appels d'offres",
            self::ComplaintChannel, self::ImprovementSource => 'Qualité',
            default => 'Région',
        };
    }

    /** One sentence saying where the values of the list are used (administration page). */
    public function description(): string
    {
        if ($this->isRegion()) {
            return "Valeurs du fichier d'import des stagiaires de la Région : chaque valeur porte la clé attendue par la Région.";
        }

        return match ($this) {
            self::Das => 'Domaines qui rangent les formations, les fiches et les droits « par DAS ».',
            self::PipelineStage => 'Colonnes du pipeline des opportunités, avec leur probabilité de signature.',
            self::ActionType => 'Types des actions commerciales (appel, rendez-vous…) et leur place dans le planning.',
            self::ActionResult => "Résultat noté à la fin d'une action commerciale.",
            self::ContactOrigin => "D'où vient un contact ou une opportunité.",
            self::LossReason => 'Motif choisi quand une opportunité est perdue.',
            self::QuoteCancelReason => 'Motif choisi quand un devis est annulé (il ne compte plus dans les statistiques).',
            self::Priority => 'Priorité des opportunités et des actions.',
            self::EstablishmentType => "Type d'établissement d'une entreprise.",
            self::Sector => "Secteur d'activité d'une entreprise.",
            self::CompanySize => "Tranche d'effectif d'une entreprise.",
            self::LegalFormOrg => "Forme juridique d'une organisation cliente.",
            self::DecisionRole => "Rôle d'un interlocuteur dans la décision d'achat.",
            self::OrganisationType => "Nature d'une organisation (entreprise, financeur, prescripteur…).",
            self::ProfessionalSituation => "Situation professionnelle d'une personne avant la formation.",
            self::EducationLevel => "Niveau de diplôme d'une personne.",
            self::FundingMode => 'Façon dont une formation est financée, proposée sur le devis et le dossier.',
            self::FundingType => "Type d'un financeur sur un dossier (OPCO, Région, CPF…), repris dans le BPF.",
            self::AbandonReason => 'Motif noté quand un stagiaire abandonne sa formation.',
            self::CancelReason => "Motif d'annulation d'un dossier ou d'une session (force majeure, indemnité facturée…).",
            self::BpfCategory => 'Catégorie des stagiaires dans le bilan pédagogique et financier.',
            self::TrainingModality => "Modalité d'une formation ou d'une session (présentiel, distanciel…).",
            self::ModuleFamily => "Familles qui regroupent les modules d'une formation dans le livret d'apprentissage.",
            self::ExitSituation => "Situation d'un stagiaire à la sortie de la formation.",
            self::CandidatureRefusalReason => "Motif noté quand une candidature n'est pas retenue.",
            self::PaymentMethod => "Mode de règlement d'une facture.",
            self::CommitmentType => "Nature d'un engagement public (marché, accord-cadre…).",
            self::CommitmentBillingMode => "Façon dont un marché est facturé (par dossier, à l'acompte…).",
            self::PricingUnit => "Unité du prix d'un lot de marché (heure stagiaire, place, forfait…).",
            self::TenderStage => "Étapes du suivi d'un appel d'offres.",
            self::TenderRole => "Rôle de l'organisme dans un groupement.",
            self::TenderLotResult => "Résultat d'un lot d'appel d'offres (gagné, perdu…).",
            self::TenderDocumentType => "Pièces à fournir dans la réponse à un appel d'offres.",
            self::ComplaintChannel => 'Canal par lequel une réclamation est reçue.',
            self::ImprovementSource => "Origine d'une action d'amélioration.",
            self::PartnerUnit => "Unité du prix d'une formation partenaire (jour, stagiaire, forfait).",
            default => '',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Das => 'Domaines d\'activité stratégiques (DAS)',
            self::PipelineStage => 'Étapes du pipeline',
            self::ActionType => 'Types d\'action',
            self::ActionResult => 'Résultats d\'action',
            self::ContactOrigin => 'Origines de contact',
            self::LossReason => 'Motifs de perte',
            self::QuoteCancelReason => 'Motifs d\'annulation (devis)',
            self::EstablishmentType => 'Types d\'établissement',
            self::Sector => 'Secteurs d\'activité',
            self::CompanySize => 'Tailles d\'entreprise',
            self::Priority => 'Priorités',
            self::FundingMode => 'Modes de financement',
            self::ProfessionalSituation => 'Situations professionnelles',
            self::LegalFormOrg => 'Formes juridiques (organisations clientes)',
            self::DecisionRole => 'Rôles dans la décision',
            self::FundingType => 'Types de financeur (dossiers)',
            self::AbandonReason => 'Motifs d\'abandon',
            self::CancelReason => 'Motifs d\'annulation (dossiers et sessions)',
            self::BpfCategory => 'Catégories de stagiaires (BPF)',
            self::EducationLevel => 'Niveaux de diplôme',
            self::TrainingModality => 'Modalités de formation',
            self::ModuleFamily => 'Familles de modules',
            self::CandidatureRefusalReason => 'Motifs de non-admission (candidatures)',
            self::PaymentMethod => 'Modes de règlement (factures)',
            self::OrganisationType => 'Types d\'organisation (entreprises, financeurs…)',
            self::ComplaintChannel => 'Canaux de réception des réclamations (Qualité)',
            self::ImprovementSource => 'Origines des actions d\'amélioration (Qualité)',
            self::CommitmentType => 'Types d\'engagement public (marchés)',
            self::CommitmentBillingMode => 'Modes de facturation des marchés',
            self::PricingUnit => 'Unités de prix des lots (marchés)',
            self::TenderStage => 'Étapes des appels d\'offres',
            self::TenderRole => 'Rôles en groupement (appels d\'offres)',
            self::TenderLotResult => 'Résultats des lots (appels d\'offres)',
            self::TenderDocumentType => 'Pièces de la réponse (appels d\'offres)',
            self::ExitSituation => 'Situations de sortie des stagiaires',
            self::PartnerUnit => 'Unités de prix des partenaires',
            self::RegionStreetExtension => 'Région – Extensions de voie',
            self::RegionStreetType => 'Région – Types de voie',
            self::RegionGeneralObjective => 'Région – Objectifs généraux',
            self::RegionProfessionalSituation => 'Région – Situations professionnelles',
            self::RegionBoe => 'Région – Obligation d\'emploi (BOE)',
            self::RegionSchoolLevel => 'Région – Niveaux de scolarité et de certification',
            self::RegionLastClass => 'Région – Dernières classes suivies',
            self::RegionCertification => 'Région – Certifications',
            self::RegionSocioCategory => 'Région – Catégories socioprofessionnelles',
            self::RegionContractType => 'Région – Types de contrat',
            self::RegionContractDuration => 'Région – Durées du dernier contrat',
            self::RegionProfessionalDomain => 'Région – Domaines professionnels',
            self::RegionPublicCategory => 'Région – Catégories de public',
            self::RegionRemunerationType => 'Région – Types de rémunération',
            self::RegionSocialProtection => 'Région – Régimes de protection sociale',
            self::RegionPrescriberType => 'Région – Types de prescripteur',
        };
    }

    /**
     * Only stage lists (pipeline, appels d'offres) carry a closing probability (0-100) and an outcome.
     */
    public function hasProbability(): bool
    {
        return $this === self::PipelineStage || $this === self::TenderStage;
    }

    /**
     * Action types carry their place in the CRM planning (meta.planning:
     * « meeting », « call » or none), set by the organisme.
     */
    public function hasPlanning(): bool
    {
        return $this === self::ActionType;
    }

    /**
     * One open pipeline stage per organisme may be flagged meta.quote_stage:
     * sending a quote moves an opportunity that is not past it there.
     */
    public function hasQuoteStage(): bool
    {
        return $this === self::PipelineStage;
    }

    /**
     * Action results carry a « joint » flag (meta.reached, lot 1e): a call
     * done with such a result counts as answered in the dashboards.
     */
    public function hasReached(): bool
    {
        return $this === self::ActionResult;
    }

    /**
     * Abandon reasons carry a « force majeure » flag (meta.force_majeure):
     * a force majeure abandon never costs a dédit (spec lot 2a § 5.6).
     */
    public function hasForceMajeure(): bool
    {
        return $this === self::AbandonReason;
    }

    /**
     * Cancel reasons carry a « billable cancellation » flag
     * (meta.billable_cancellation): a session of a « session » lot of
     * Marches cancelled for such a reason bills the lot's cancellation fee.
     */
    public function hasBillableCancellation(): bool
    {
        return $this === self::CancelReason;
    }

    /**
     * Funding types carry the kind of contractant they fund by default
     * (meta.default_for: organisation|person): the initial funding of a
     * dossier created from a quote. One item per kind at most; none: no
     * initial funding.
     */
    public function hasDefaultFor(): bool
    {
        return $this === self::FundingType;
    }

    /**
     * Funding types may be billed outside the TMS (meta.external_billing,
     * e.g. the CPF through EDOF): their share comes off the contractant's
     * invoice and no invoice of the TMS is issued for it (0.9).
     */
    /** A funding type paid by the OPCO of the contractant's collective agreement (meta.opco). */
    public function hasOpco(): bool
    {
        return $this === self::FundingType;
    }

    /** A funding mode gives the dossier a funding type (meta.funding_type_id). */
    public function hasFundingType(): bool
    {
        return $this === self::FundingMode;
    }

    public function hasExternalBilling(): bool
    {
        return $this === self::FundingType;
    }

    /**
     * Organisation types carry a « cliente » flag (meta.client): an
     * entreprise with such a role, or with no role, shows its commercial
     * status (prospect, client, inactif); an OPCO or a sous-traitant does not.
     */
    public function hasClient(): bool
    {
        return $this === self::OrganisationType;
    }

    /** A closed list of the Région trainee import: its values carry the Région key (meta.region_key). */
    public function isRegion(): bool
    {
        return str_starts_with($this->value, 'region_');
    }

    /**
     * Organisation types carry a « prescripteur » flag (meta.prescriber, Marchés
     * M6b): such an organisation gets its Région prescriber code.
     */
    public function hasPrescriber(): bool
    {
        return $this === self::OrganisationType;
    }

    /**
     * Organisation types carry a « partenaire » kind (meta.partner:
     * subcontractor|reseller): such an organisation is offered as a partner
     * in CRM › Partenaires.
     */
    public function hasPartner(): bool
    {
        return $this === self::OrganisationType;
    }
}
