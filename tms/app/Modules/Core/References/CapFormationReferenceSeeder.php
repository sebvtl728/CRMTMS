<?php

namespace App\Modules\Core\References;

use App\Modules\Core\Companies\LegalForm;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Default values of CAP FORMATION (first customer), offered when provisioning
 * an organisme (--seed-cap) and editable afterwards in the administration.
 *
 * Idempotent: an item is matched on (list, code); existing items (edited,
 * deactivated or deleted by the organisme) are never touched or recreated.
 */
final class CapFormationReferenceSeeder
{
    /**
     * Pipeline stages: label => [probability, outcome]. Won and lost are
     * system stages (closing outcomes the pipeline relies on).
     */
    private const STAGES = [
        'Nouveau' => [10, null],
        'Contacté' => [20, null],
        'Étude' => [40, null],
        'Proposition' => [60, null],
        'Négociation' => [80, null],
        'Gagné' => [100, 'won'],
        'Perdu' => [0, 'lost'],
    ];

    /** The action result that counts a call as answered (meta.reached, lot 1e), by code. */
    public const REACHED = 'reussi';

    /** Abandon reasons that are a force majeure (never a dédit), by code. */
    private const FORCE_MAJEURE = ['maladie', 'accident'];

    /** Funding types funding a new dossier by default (meta.default_for), by code. */
    private const DEFAULT_FOR = ['entreprise' => 'organisation', 'personnel' => 'person'];

    /** Funding types billed outside the TMS (meta.external_billing, 0.9: the CPF, through EDOF), by code. */
    private const EXTERNAL_BILLING = ['cpf'];

    /** Funding types paid by the OPCO of the contractant's collective agreement (meta.opco), by code. */
    private const OPCO_FUNDED = ['opco'];

    /** Organisation types that fund dossiers (meta.funder) and their kind (meta.funder_kind, Finance › Financeurs), by code. */
    private const FUNDERS = ['opco' => 'opco', 'financeur-public' => 'public'];

    /** Organisation types showing the commercial status (meta.client), by code. */
    private const CLIENTS = ['entreprise-cliente'];

    /** Organisation types that orient trainees (meta.prescriber, Marchés M6b: Région prescriber code), by code. */
    private const PRESCRIBERS = ['prescripteur'];

    /** @var array<string, string> organisation type code => meta.partner */
    private const PARTNERS = ['sous-traitant' => 'subcontractor', 'revendeur' => 'reseller'];

    /** @var list<string> funding modes created by the current run (linked to their funding type). */
    private static array $created = [];

    /**
     * Stages of the appels d'offres (Marches M3): label => [probability,
     * outcome, meta.tender]. « Infructueux » is a lost stage the lots lead to
     * (meta.tender, read by Marches, never the code).
     */
    private const TENDER_STAGES = [
        'Veille' => [10, null, null],
        'Go/No-go' => [20, null, null],
        'En rédaction' => [40, null, null],
        'Déposé' => [60, null, null],
        'Gagné' => [100, 'won', null],
        'Perdu' => [0, 'lost', null],
        'Infructueux' => [0, 'lost', 'unsuccessful'],
    ];

    /** meta of the tender lists (Marches reads it, never the code), by list then label. */
    private const TENDER_META = [
        'tender_role' => ['Seul' => ['role' => 'solo'], 'Mandataire' => ['role' => 'lead'], 'Co-traitant' => ['role' => 'member'], 'Sous-traitant' => ['role' => 'subcontractor']],
        'tender_lot_result' => ['Gagné' => ['outcome' => 'won'], 'Perdu' => ['outcome' => 'lost'], 'Infructueux' => ['outcome' => 'unsuccessful']],
        'loss_reason' => ['Non répondu' => ['tender' => 'no_go'], 'Lots non retenus' => ['tender' => 'lots_lost'], 'Infructueux' => ['tender' => 'unsuccessful']],
    ];

    /** The stage a sent quote brings its opportunity to (meta.quote_stage). */
    private const QUOTE_STAGE = 'Proposition';

    /**
     * Action types shown in the CRM planning (meta.planning), by code.
     *
     * @var array<string, string>
     */
    private const PLANNING = ['prise-de-rendez-vous' => 'meeting', 'rendez-vous-physique' => 'meeting', 'appel' => 'call'];

    /** meta.billing of the commitment billing modes, in the order of VALUES (Marches M4 reads it, never the code). */
    private const BILLING_MODES = ['dossier', 'lot_hours', 'per_place', 'schedule'];

    /** meta.unit of the pricing units, in the order of VALUES. */
    private const PRICING_UNITS = ['hour', 'place', 'flat', 'session'];

    /** Cancel reasons that bill the cancellation fee of a « session » lot (meta.billable_cancellation, Marches reads it). */
    private const BILLABLE_CANCELLATION = ['annulee-par-le-commanditaire'];

    /** meta.family of the exit situations, in the order of VALUES (Marches and the Région export read it, never the code). */
    private const EXIT_FAMILIES = ['employment', 'training', 'seeking', 'other'];

    /** @var array<string, list<string>> */
    private const VALUES = [
        'das' => ['Métiers supports', 'Compétences transversales', 'Hôtellerie-restauration', 'Mobilités professionnelles'],
        'action_type' => ['Prise de rendez-vous', 'Rappel', 'Envoi de nouveauté', 'Suivi', 'Rendez-vous physique', 'Envoi de devis', 'Appel', 'E-mail', 'Note'],
        'action_result' => ['Réussi', 'Échec', 'En attente', 'À replanifier'],
        'contact_origin' => ['Salon', 'Recommandation', 'Site web', 'Appel à froid', 'Réseau', 'Réseaux sociaux', 'Appel entrant'],
        'priority' => ['Urgent', 'Élevé', 'Moyen', 'Bas'],
        'establishment_type' => ['Restaurant traditionnel', 'Restauration rapide', 'Restauration collective', 'Hôtel-restaurant', 'Hôtel', 'Autre'],
        'company_size' => ['0 salarié', '1-9', '10-49', '50-249', '250 et plus'],
        'funding_mode' => ['CPF', 'OPCO', 'France Travail', 'Entreprise', 'Personnel', 'Région', 'Autre'],
        'professional_situation' => ['Salarié', "Demandeur d'emploi", 'Indépendant', 'En reconversion', 'Étudiant', 'Autre'],
        'decision_role' => ['Décideur', 'Prescripteur', 'Utilisateur', 'Financeur', 'Autre'],
        'module_family' => ['Bloc disciplinaire', 'Bloc transversal', 'Remise à niveau'],
        'loss_reason' => ['Prix', 'Financement refusé', 'Concurrent', 'Pas de besoin', 'Calendrier', 'Sans réponse', 'Autre', 'Non répondu', 'Lots non retenus', 'Infructueux'],
        'quote_cancel_reason' => ['Erreur de saisie', 'Doublon', 'Projet reporté', 'Formation annulée', 'Remplacé par un autre devis', 'Autre'],
        'funding_type' => ['OPCO', 'Entreprise', 'CPF', 'France Travail', 'Région', 'Personnel'],
        'abandon_reason' => ['Démission', 'Maladie', 'Accident', 'Licenciement', 'Convenance personnelle', 'Autre'],
        'cancel_reason' => ['Effectif insuffisant', 'Demande du client', 'Report', 'Formateur indisponible', 'Financement refusé', 'Autre', 'Annulée par le commanditaire'],
        'bpf_category' => ["Salariés d'employeurs privés", "Demandeurs d'emploi", 'Particuliers', 'Autres'],
        'candidature_refusal_reason' => ['Niveau insuffisant', 'Projet non adapté', 'Pas d\'entreprise d\'accueil', 'Places complètes', 'Autre'],
        'education_level' => ['Sans diplôme', 'Niveau 3 (CAP, BEP)', 'Niveau 4 (baccalauréat)', 'Niveau 5 (bac +2)', 'Niveau 6 (bac +3, bac +4)', 'Niveau 7 (bac +5)', 'Niveau 8 (doctorat)'],
        'payment_method' => ['Virement', 'Chèque', 'Carte bancaire', 'Espèces', 'Prélèvement'],
        'complaint_channel' => ['E-mail', 'Téléphone', 'Courrier', 'Questionnaire', 'Oral', 'Autre'],
        'improvement_source' => ['Réclamation', 'Questionnaire', 'Audit', 'Interne', 'Veille'],
        'organisation_type' => ['Entreprise cliente', 'OPCO', 'Financeur public', 'Sous-traitant', 'Co-traitant', 'Prescripteur', 'Revendeur'],
        'partner_unit' => ['Jour', 'Stagiaire', 'Forfait'],
        'training_modality' => ['Présentiel', 'Distanciel (classe virtuelle)', 'FOAD / e-learning', 'Mixte'],
        'commitment_type' => ['Marché', 'Accord-cadre', 'Convention / subvention', 'Aide individuelle'],
        'commitment_billing_mode' => ['Par dossier', 'Global par lot', 'Forfait par place', 'Avance – acomptes – solde'],
        'pricing_unit' => ['Heure stagiaire', 'Place', 'Forfait', 'Session (forfait)'],
        'tender_role' => ['Seul', 'Mandataire', 'Co-traitant', 'Sous-traitant'],
        'tender_lot_result' => ['En attente', 'Gagné', 'Perdu', 'Infructueux'],
        'tender_document_type' => ['DC1', 'DC2', 'Mémoire technique', 'BPU / DPGF', 'Attestations fiscales et sociales', 'Kbis', 'Références'],
        'exit_situation' => ['Emploi', 'Formation', 'Recherche d\'emploi', 'Autre'],
        'sector' => ['Hôtellerie-restauration', 'Commerce', 'Industrie', 'Services', 'Santé-social', 'Collectivité', 'Autre'],
    ];

    public static function run(Tenant $tenant): void
    {
        app(TenantContext::class)->run($tenant, function (): void {
            foreach (self::VALUES as $list => $labels) {
                foreach ($labels as $i => $label) {
                    $code = Str::slug($label);
                    $planning = $list === ReferenceList::ActionType->value ? (self::PLANNING[$code] ?? null) : null;
                    $meta = $planning === null ? null : ['planning' => $planning];
                    if ($list === ReferenceList::ActionResult->value && $code === self::REACHED) {
                        $meta = ['reached' => true];
                    }
                    if ($list === ReferenceList::AbandonReason->value && in_array($code, self::FORCE_MAJEURE, true)) {
                        $meta = ['force_majeure' => true];
                    }
                    if ($list === ReferenceList::CancelReason->value && in_array($code, self::BILLABLE_CANCELLATION, true)) {
                        $meta = ['billable_cancellation' => true];
                    }
                    if ($list === ReferenceList::FundingType->value && isset(self::DEFAULT_FOR[$code])) {
                        $meta = ['default_for' => self::DEFAULT_FOR[$code]];
                    }
                    if ($list === ReferenceList::FundingType->value && in_array($code, self::EXTERNAL_BILLING, true)) {
                        $meta = [...$meta ?? [], 'external_billing' => true];
                    }
                    if ($list === ReferenceList::FundingType->value && in_array($code, self::OPCO_FUNDED, true)) {
                        $meta = [...$meta ?? [], 'opco' => true];
                    }
                    if ($list === ReferenceList::OrganisationType->value && isset(self::FUNDERS[$code])) {
                        $meta = ['funder' => true, 'funder_kind' => self::FUNDERS[$code]];
                    }
                    if ($list === ReferenceList::OrganisationType->value && in_array($code, self::CLIENTS, true)) {
                        $meta = ['client' => true];
                    }
                    if ($list === ReferenceList::OrganisationType->value && in_array($code, self::PRESCRIBERS, true)) {
                        $meta = ['prescriber' => true];
                    }
                    if ($list === ReferenceList::OrganisationType->value && isset(self::PARTNERS[$code])) {
                        $meta = ['partner' => self::PARTNERS[$code]];
                    }
                    if ($list === ReferenceList::CommitmentBillingMode->value) {
                        $meta = ['billing' => self::BILLING_MODES[$i]];
                    }
                    if ($list === ReferenceList::PricingUnit->value) {
                        $meta = ['unit' => self::PRICING_UNITS[$i]];
                    }
                    if ($list === ReferenceList::ExitSituation->value) {
                        $meta = ['family' => self::EXIT_FAMILIES[$i]];
                    }
                    $meta = self::TENDER_META[$list][$label] ?? $meta;
                    self::ensure(ReferenceList::from($list), $code, $label, $i + 1, $meta);
                }
            }

            $position = 1;
            foreach (self::STAGES as $label => [$probability, $outcome]) {
                self::ensure(
                    ReferenceList::PipelineStage,
                    Str::slug($label),
                    $label,
                    $position++,
                    ['probability' => $probability, 'outcome' => $outcome, ...($label === self::QUOTE_STAGE ? ['quote_stage' => true] : [])],
                    $outcome !== null,
                );
            }

            $position = 1;
            foreach (self::TENDER_STAGES as $label => [$probability, $outcome, $tender]) {
                self::ensure(
                    ReferenceList::TenderStage,
                    Str::slug($label),
                    $label,
                    $position++,
                    ['probability' => $probability, 'outcome' => $outcome, ...($tender === null ? [] : ['tender' => $tender])],
                    $outcome !== null,
                );
            }

            // A new funding mode gives the dossier the funding type of the same code (meta.funding_type_id).
            $types = ReferenceItem::query()->where('list', ReferenceList::FundingType)->pluck('id', 'code');
            foreach (ReferenceItem::query()->where('list', ReferenceList::FundingMode)->whereIn('code', self::$created)->get() as $mode) {
                if (isset($types[$mode->code])) {
                    $mode->update(['meta' => [...$mode->meta ?? [], 'funding_type_id' => $types[$mode->code]]]);
                }
            }
            self::$created = [];

            // Organisation legal forms mirror the LegalForm enum labels.
            foreach (LegalForm::cases() as $i => $form) {
                self::ensure(ReferenceList::LegalFormOrg, Str::slug($form->label()), $form->label(), $i + 1);
            }

            // Closed lists of the Région trainee import (Marchés M6b), after the lists they propose from.
            RegionReferenceSeeder::run();
        });
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private static function ensure(ReferenceList $list, string $code, string $label, int $position, ?array $meta = null, bool $system = false): void
    {
        // Matched on the ORIGINAL code, deleted rows included: a value the
        // organisme deleted is not resurrected by a re-run.
        $exists = ReferenceItem::withTrashed()->where('list', $list)->where('code', $code)->exists();
        if ($exists) {
            return;
        }

        if ($list === ReferenceList::FundingMode) {
            self::$created[] = $code;
        }
        ReferenceItem::create([
            'list' => $list,
            'code' => $code,
            'label' => $label,
            'position' => $position,
            'is_system' => $system,
            'meta' => $meta,
        ]);
    }
}
