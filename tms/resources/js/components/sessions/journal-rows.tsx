import { Badge } from '@/components/ui/badge';
import { formatDay } from '@/lib/crm';

/** One séance of a month of the booklet (MonthJournal, server). */
export interface JournalRow {
    seance_id: string;
    date: string;
    start: string;
    end: string;
    module: string;
    status: 'present' | 'partial' | 'absent' | null;
    work: string | null;
    observation: string | null;
    /** « work »: the trainer still has to write it; « attendance »: not entered yet (the trainer only). */
    state: 'ok' | 'work' | 'attendance';
}

export interface MonthJournal {
    rows: JournalRow[];
    /** Completed after the trainee signed. */
    added: JournalRow[];
    /** Moved or completed after the visa: the centre only. */
    outside?: JournalRow[];
    /** Séances a signature would not cover now. */
    pending: number;
    signed: boolean;
    fingerprint: string;
}

/** The séances of a month, once written by the trainer for the whole group: date, module, work, observation. */
export function JournalRows({ rows, label }: { rows: JournalRow[]; label: string }) {
    if (rows.length === 0) return null;

    return (
        <ul aria-label={label} className="divide-y rounded-md border text-sm">
            {rows.map((r) => (
                <li key={r.seance_id} className="grid gap-1 p-3 sm:grid-cols-[11rem_1fr] sm:gap-4">
                    <div>
                        <p className="font-semibold">{formatDay(r.date)}</p>
                        <p className="text-muted-foreground text-xs">
                            {r.start}–{r.end} · {r.module}
                        </p>
                    </div>
                    <div className="grid gap-1">
                        {r.state === 'attendance' && (
                            <p>
                                <Badge variant="outline">Présence à saisir</Badge>
                            </p>
                        )}
                        {r.state === 'work' && <p className="text-muted-foreground">À compléter par le formateur</p>}
                        {r.status === 'absent' && <p className="text-muted-foreground">Absent</p>}
                        {r.work && <p className="whitespace-pre-line">{r.work}</p>}
                        {r.observation && (
                            <p className="whitespace-pre-line">
                                <span className="text-muted-foreground">Observation : </span>
                                {r.observation}
                            </p>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** « 2 séances de janvier 2027 ne seront pas couvertes… », before signing. */
export function PendingNotice({ journal, month }: { journal: MonthJournal; month: string }) {
    if (journal.signed || journal.pending === 0) return null;

    return (
        <p className="text-muted-foreground text-sm">
            {journal.pending === 1
                ? `1 séance de ${month.toLowerCase()} n'est pas complète ou n'a pas encore eu lieu : la signature ne la couvrira pas.`
                : `${journal.pending} séances de ${month.toLowerCase()} ne sont pas complètes ou n'ont pas encore eu lieu : la signature ne les couvrira pas.`}
        </p>
    );
}
