import { type Option } from '@/lib/crm';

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
}

export interface InfoMeetingDetail extends InfoMeetingSummary {
    das: string | null;
    origin: string | null;
    responsible: string | null;
    trainings: { id: string; title: string; active: boolean }[];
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
