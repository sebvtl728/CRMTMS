export type Place = 'company' | 'centre';
export type Weeks = Record<'w1' | 'w2' | 'w3' | 'w45', string | null>;

export const WEEKS: { key: keyof Weeks; label: string }[] = [
    { key: 'w1', label: 'Semaine 1' },
    { key: 'w2', label: 'Semaine 2' },
    { key: 'w3', label: 'Semaine 3' },
    { key: 'w45', label: 'Semaine 4-5' },
];

export const PLACE_LABEL: Record<Place, string> = { company: 'En entreprise', centre: 'En centre de formation' };

export interface GridSkill {
    key: string;
    title: string;
    centre: string | null;
    company: string | null;
}

export interface Grid {
    types: { title: string; competences: { key?: string; title: string; centre?: string | null; skills: GridSkill[] }[] }[];
    orphans: number;
}

export const textareaClass =
    'border-input bg-background focus:ring-ring w-full rounded-md border px-3 py-2 text-sm focus:ring-2 focus:outline-hidden disabled:opacity-60';
