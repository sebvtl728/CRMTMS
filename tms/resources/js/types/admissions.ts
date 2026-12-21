import { type Option } from '@/lib/crm';

/** Values of the Région lists of the situation at entry, keyed by list. */
export type RegionLists = Record<
    | 'region_last_class'
    | 'region_certification'
    | 'region_school_level'
    | 'region_socio_category'
    | 'region_contract_type'
    | 'region_contract_duration'
    | 'region_professional_domain',
    Option[]
>;

/** The situation of a candidate at entry (EntrySituation): null until answered. */
export interface EntrySituation {
    france_travail_registered: boolean | null;
    france_travail_registered_on: string | null;
    are_beneficiary: boolean | null;
    rsa_beneficiary: boolean | null;
    aah_beneficiary: boolean | null;
    other_allowance_beneficiary: boolean | null;
    recent_school_leaver: boolean | null;
    last_class_id: string | null;
    last_class_year: number | null;
    certification_id: string | null;
    certification_level_id: string | null;
    certification_year: number | null;
    last_job_title: string | null;
    socio_category_id: string | null;
    contract_type_id: string | null;
    contract_duration_id: string | null;
    contract_end_year: number | null;
    professional_domain_id: string | null;
}

/** Options of the candidature forms (CandidatureController::options). */
export interface AdmissionOptions {
    statuses: Option[];
    contract_types: Option[];
    pathways: Option[];
    refusal_reasons: Option[];
    das: Option[];
    origins: Option[];
    education_levels: Option[];
    situations: Option[];
    funding_types: Option[];
    /** Situation at entry: active values of the Région lists, keyed by list. */
    region: RegionLists;
    users: Option[];
    training_options: (Option & { rncp_code: string | null; das_id: string | null })[];
    sessions: { id: string; label: string; starts_on: string }[];
}

export interface CandidatureFileRow {
    id: string;
    kind: string;
    name: string;
    size: number;
    created_at: string | null;
    href: string;
}

export interface Alternance {
    contract_type: string;
    contract_type_label: string;
    employer: { id: string; label: string } | null;
    tutor: { id: string; label: string } | null;
    /** Who signs the booklet for the company. */
    employer_signer: { id: string; label: string } | null;
    starts_on: string;
    ends_on: string;
    opco: { id: string; label: string } | null;
}

/** A candidature as its page shows it (CandidaturePresenter::show). */
export interface Candidature {
    id: string;
    number: string;
    status: string;
    status_label: string;
    /** Paris day the candidature was put « En attente », while it is. */
    on_hold_since: string | null;
    pathway: 'alternance' | 'trainee' | null;
    pathway_label: string | null;
    person: {
        id: string;
        label: string;
        anonymised: boolean;
        trashed: boolean;
        email: string | null;
        phone: string | null;
        mobile: string | null;
        birth_date: string | null;
        education_level_id: string | null;
        professional_situation_id: string | null;
        crm_href: string | null;
    };
    training: { id: string; title: string; rncp_code: string | null } | null;
    rncp_code: string | null;
    target_session: { id: string; label: string; starts_on: string } | null;
    info_meeting: {
        id: string;
        title: string;
        day: string;
        starts: string;
        ends: string;
        location: string | null;
        attendance: 'present' | 'absent' | null;
        url: string;
        trashed: boolean;
    } | null;
    das: { id: string; label: string | null };
    responsible_user_id: string | null;
    origin_id: string | null;
    prescriber: { id: string; label: string } | null;
    prescription_number: string | null;
    prescribed_on: string | null;
    france_travail_id: string | null;
    last_diploma: string | null;
    legal_representative: Partial<Record<'last_name' | 'first_name' | 'relationship' | 'phone' | 'email', string>> | null;
    /** Situation at entry (Région trainee import). */
    situation: EntrySituation;
    positioning_sent_on: string | null;
    positioning_received_on: string | null;
    positioning_result: string | null;
    /** The test is asked for this candidature (its switch, else its training). */
    positioning_required: boolean;
    /** Its own switch: null follows the training. */
    positioning_override: boolean | null;
    training_positioning_test: boolean;
    interview_at: string | null;
    interviewer_user_id: string | null;
    decision_reason_id: string | null;
    decision_reason_label: string | null;
    dossier_id: string | null;
    dossier: { id: string; number: string; href: string; trashed: boolean } | null;
    alternance: Alternance | null;
    /** Modules of the training and the exemptions of the candidate (apprenticeship booklet). */
    booklet: { modules: { id: string; title: string; duration_hours: string | null; dispensed: boolean }[] };
    /** « Carte d'étudiant des métiers »: what it still misses; null without a contract. */
    student_card: { missing: string[] } | null;
    files: CandidatureFileRow[];
    is_minor: boolean;
    /** The interview report PDF is archived: the « Dossier de formation » card shows from then on. */
    interview_report_archived: boolean;
    deleted_at: string | null;
    /** Only with the right « Voir les données sensibles des candidats ». */
    rqth?: boolean;
    adaptation_needs?: string | null;
    interview_report?: string | null;
}

export interface CustomField {
    id: string;
    label: string;
    type: 'text' | 'textarea' | 'number' | 'date' | 'boolean' | 'choice' | 'file' | 'nir';
    options: string[] | null;
    required_for_admission: boolean;
    value: string | boolean | null;
    /** Sensitive (social security number) and the viewer lacks the right: no value sent. */
    hidden?: boolean;
}

/** A row of the candidature list (CandidatureRows::row). */
export interface CandidatureRow {
    id: string;
    number: string;
    person: string;
    status: string;
    status_label: string;
    training: string | null;
    rncp_code: string | null;
    das: string | null;
    responsible: string | null;
    pathway: 'alternance' | 'trainee' | null;
    pathway_label: string | null;
    has_contract: boolean;
    contract_type: string | null;
    employer: string | null;
    contract_starts_on: string | null;
    contract_ends_on: string | null;
    dossier: string | null;
    kind: 'Stagiaire' | 'Alternant' | null;
}

/** Place of a stage on the path (CandidatureStatus::rank), -1 for the exits. */
export const STAGE_RANK: Record<string, number> = {
    identified: 0,
    positioning_sent: 1,
    positioning_received: 2,
    interview: 3,
    // A decision put off: past the interview, before « Admis ».
    on_hold: 3.5,
    admitted: 4,
    rejected: -1,
    withdrawn: -1,
};

export function stageVariant(status: string): 'default' | 'secondary' | 'outline' | 'destructive' {
    if (status === 'admitted') return 'default';
    if (status === 'rejected' || status === 'withdrawn') return 'outline';

    return 'secondary';
}
