import { type Option } from '@/lib/crm';
import { type RegionLists } from '@/types/admissions';

export interface InfoMeetingCounts {
    pending: number;
    validated: number;
    discarded: number;
}

export interface InfoMeetingSummary {
    id: string;
    title: string;
    /** Paris day, Y-m-d. */
    day: string;
    starts: string;
    ends: string;
    location: string | null;
}

export interface InfoMeetingRow extends InfoMeetingSummary {
    das: string | null;
    responsible: string | null;
    counts: InfoMeetingCounts;
    /** Candidatures registered to the meeting and their attendance. */
    attendance: { registered: number; present: number; absent: number };
}

/** Figures of one meeting (« Bilan »). */
export interface InfoMeetingStats {
    registered: number;
    present: number;
    absent: number;
    unmarked: number;
    /** Present among the marked, in %; null while nobody is marked. */
    rate: number | null;
    forms_filled: number;
    qr_candidatures: number;
    tests_sent: number;
    interviews: number;
}

export interface InfoMeetingDetail extends InfoMeetingSummary {
    das: string | null;
    origin: string | null;
    responsible: string | null;
    training_list: { id: string; title: string; active: boolean }[];
    trashed: boolean;
}

export interface InfoMeetingOptions {
    das: Option[];
    origins: Option[];
    users: Option[];
    training_options: (Option & { das_id: string })[];
}

export interface InfoMeetingForm {
    id: string;
    title: string;
    starts_at: string;
    ends_at: string;
    location: string | null;
    das_id: string;
    origin_id: string | null;
    responsible_user_id: string | null;
    training_ids: string[];
    das_locked: boolean;
}

const dayFormat = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

/** « mardi 15 décembre 2026 » from a Y-m-d day. */
export function formatDay(day: string): string {
    return dayFormat.format(new Date(`${day}T00:00:00Z`));
}

export interface EntryFormFields {
    training_options: Option[];
    situations: Option[];
    education_levels: Option[];
    civilities: Option[];
    custom_fields: { id: string; label: string; type: 'text' | 'textarea' | 'number' | 'date' | 'boolean' | 'choice'; options: string[] | null }[];
    /** « Votre situation » (Région data): null when no training of the meeting asks it. */
    region: {
        lists: RegionLists;
        countries: { code: string; label: string }[];
        nir: boolean;
        /** Trainings funded by the Région: ticking one makes the notice's answers compulsory. */
        required_for: string[];
    } | null;
}

/** « Votre situation »: administrative identity and situation at entry, all optional. */
export type RegionEntry = Record<string, string | boolean | number | null>;

export type EntryData = {
    civility: string | null;
    first_name: string;
    last_name: string;
    birth_date: string;
    mobile: string;
    email: string;
    address_line1: string;
    address_line2: string;
    postal_code: string;
    city: string;
    professional_situation_id: string | null;
    education_level_id: string | null;
    last_diploma: string;
    france_travail_id: string;
    training_ids: string[];
    custom_values: Record<string, string | boolean>;
    region: RegionEntry;
    consent: boolean;
};

export const emptyEntry = (): EntryData => ({
    civility: null,
    first_name: '',
    last_name: '',
    birth_date: '',
    mobile: '',
    email: '',
    address_line1: '',
    address_line2: '',
    postal_code: '',
    city: '',
    professional_situation_id: null,
    education_level_id: null,
    last_diploma: '',
    france_travail_id: '',
    training_ids: [],
    custom_values: {},
    region: {},
    consent: false,
});

export interface InfoMeetingEntryRow {
    id: string;
    label: string;
    status: 'pending' | 'validated' | 'discarded';
    source: 'public' | 'staff';
    /** Paris time, H:i. */
    submitted_at: string;
    training_count: number;
    candidatures: number;
    discard_reason: string | null;
    birth_date: string | null;
    mobile: string | null;
    candidature_links: { number: string; training_id: string; url: string }[];
}

export interface TrainingSummaryRow {
    title: string;
    candidatures: number;
}

/** The record as typed (pending only), references and trainings by label. */
export type TypedEntry = Partial<Omit<EntryData, 'consent'>> & {
    education_level: string | null;
    professional_situation: string | null;
    training_titles: string[];
    /** « Votre situation » typed, labelled (the NIR as « renseigné »). */
    region_rows: { label: string; value: string }[];
};

export interface SimilarPerson {
    id: string;
    last_name: string;
    first_name: string | null;
    birth_date: string | null;
    organisation_label: string | null;
}

export interface EntryPreview {
    entry: TypedEntry;
    similar: SimilarPerson[];
    differences: { field: string; label: string; crm: string; entry: string }[];
    can_update_person: boolean;
    /** Personal link (« Faire remplir sa fiche »): the record goes to this candidate. */
    linked: { candidature_id: string; person_id: string; number: string; label: string } | null;
}
