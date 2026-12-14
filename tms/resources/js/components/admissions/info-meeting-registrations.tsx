import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';

export interface RegistrationRow {
    candidature_id: string;
    number: string;
    name: string;
    training: string | null;
    attendance: 'present' | 'absent' | null;
    url: string;
}

const LABELS = { present: 'Présent', absent: 'Absent' } as const;

/**
 * Candidates registered to the meeting from their candidature; attendance
 * is marked from the meeting day on (a second click on the same choice
 * clears it).
 */
export function InfoMeetingRegistrations({
    meetingId,
    rows,
    canMark,
    canUpdate,
}: {
    meetingId: string;
    rows: RegistrationRow[];
    canMark: boolean;
    canUpdate: boolean;
}) {
    const remove = (row: RegistrationRow) => {
        if (window.confirm(`Retirer ${row.name} de cette info collective ?`)) {
            router.delete(`/admissions/infos-collectives/${meetingId}/registrations/${row.candidature_id}`, { preserveScroll: true });
        }
    };
    const mark = (row: RegistrationRow, value: 'present' | 'absent') =>
        router.put(
            `/admissions/infos-collectives/${meetingId}/registrations/${row.candidature_id}`,
            { attendance: row.attendance === value ? null : value },
            { preserveScroll: true },
        );

    return (
        <section className="grid gap-3 rounded-xl border p-4" aria-labelledby="registrations-title">
            <h2 id="registrations-title" className="text-sm font-semibold">
                Inscrits ({rows.length})
            </h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucun candidat inscrit. On inscrit un candidat depuis « Nouvelle candidature ».</p>
            ) : (
                <ul className="divide-y text-sm">
                    {rows.map((row) => (
                        <li key={row.candidature_id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div className="grid">
                                <Link href={row.url} className="text-primary font-medium hover:underline">
                                    {row.name}
                                </Link>
                                <span className="text-muted-foreground">
                                    {row.number}
                                    {row.training ? ` · ${row.training}` : ''}
                                </span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {canMark ? (
                                    <div className="flex gap-1" role="group" aria-label={`Présence de ${row.name}`}>
                                        {(['present', 'absent'] as const).map((value) => (
                                            <Button
                                                key={value}
                                                type="button"
                                                size="sm"
                                                variant={row.attendance === value ? 'default' : 'outline'}
                                                aria-pressed={row.attendance === value}
                                                onClick={() => mark(row, value)}
                                            >
                                                {LABELS[value]}
                                            </Button>
                                        ))}
                                    </div>
                                ) : (
                                    <span className="text-muted-foreground">{row.attendance ? LABELS[row.attendance] : 'Présence non notée'}</span>
                                )}
                                {canUpdate && (
                                    <Button type="button" size="sm" variant="ghost" onClick={() => remove(row)}>
                                        Retirer
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
