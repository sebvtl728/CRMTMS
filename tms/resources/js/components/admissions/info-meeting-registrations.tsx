import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { formatDate } from '@/lib/crm';
import { sendJson } from '@/lib/sessions';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

export interface RegistrationRow {
    candidature_id: string;
    number: string;
    name: string;
    training: string | null;
    attendance: 'present' | 'absent' | null;
    /** The personal record (« Faire remplir sa fiche »). */
    form: 'none' | 'sent' | 'submitted' | 'validated';
    has_email: boolean;
    url: string;
    /** Candidature stage (CandidatureStatus) and its dates, for the follow-up. */
    stage: string;
    /** alternance | trainee; null = to choose before the test. */
    pathway: string | null;
    positioning_sent_on: string | null;
    positioning_received_on: string | null;
    interview_at: string | null;
    /** An absent candidate moved to another meeting: kept here for the figures. */
    moved_to: { title: string; day: string; url: string } | null;
    reminded_at: string | null;
    reminder_status: 'pending' | 'sent' | 'failed' | null;
}

const LABELS = { present: 'Présent', absent: 'Absent' } as const;

const FORM_LABELS = { none: 'Fiche non envoyée', sent: 'Fiche envoyée par e-mail', submitted: 'Fiche remplie', validated: 'Fiche validée' } as const;

interface PersonalLink {
    url: string;
    svg: string;
    expires_on: string;
}

/**
 * Candidates registered to the meeting from their candidature; attendance
 * is marked from the meeting day on (a second click on the same choice
 * clears it). Each candidate gets a personal link to fill in their record:
 * by e-mail, on the printed convocation or as an on-screen QR code.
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
    const base = `/admissions/infos-collectives/${meetingId}`;
    const [qr, setQr] = useState<{ name: string; link: PersonalLink | null; error: string | null } | null>(null);
    const showQr = (row: RegistrationRow) => {
        setQr({ name: row.name, link: null, error: null });
        sendJson<PersonalLink>('GET', `${base}/registrations/${row.candidature_id}/invitation`).then((answer) =>
            setQr({ name: row.name, link: answer.ok ? (answer.data ?? null) : null, error: answer.ok ? null : answer.message }),
        );
    };
    const email = (row: RegistrationRow) => router.post(`${base}/registrations/${row.candidature_id}/invitation/email`, {}, { preserveScroll: true });
    const emailAll = () => {
        if (window.confirm("Envoyer le lien de sa fiche à chaque inscrit dont la fiche n'est pas remplie ?")) {
            router.post(`${base}/invitations/email`, {}, { preserveScroll: true });
        }
    };
    const open = rows.filter((row) => !row.moved_to && (row.form === 'none' || row.form === 'sent'));
    const mark = (row: RegistrationRow, value: 'present' | 'absent') =>
        router.put(
            `/admissions/infos-collectives/${meetingId}/registrations/${row.candidature_id}`,
            { attendance: row.attendance === value ? null : value },
            { preserveScroll: true },
        );

    return (
        <section className="grid gap-3 rounded-xl border p-4" aria-labelledby="registrations-title">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="registrations-title" className="text-sm font-semibold">
                    Inscrits ({rows.length})
                </h2>
                {canUpdate && open.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" size="sm" variant="outline" onClick={emailAll}>
                            Envoyer les fiches par e-mail
                        </Button>
                        <Button type="button" size="sm" variant="outline" asChild>
                            <a href={`${base}/convocations.pdf`} target="_blank" rel="noopener">
                                Imprimer les convocations
                            </a>
                        </Button>
                    </div>
                )}
            </div>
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
                                    {row.moved_to ? '' : ` · ${FORM_LABELS[row.form]}`}
                                </span>
                                {row.moved_to && (
                                    <span className="text-muted-foreground">
                                        Absent, réinscrit à{' '}
                                        <Link href={row.moved_to.url} className="text-primary hover:underline">
                                            {row.moved_to.title} du {formatDate(row.moved_to.day)}
                                        </Link>
                                    </span>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {row.moved_to ? null : canMark ? (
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
                                {canUpdate && !row.moved_to && (row.form === 'none' || row.form === 'sent') && (
                                    <>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={!row.has_email}
                                            title={
                                                row.has_email ? undefined : "Pas d'adresse e-mail : imprimez sa convocation ou montrez son QR code."
                                            }
                                            onClick={() => email(row)}
                                        >
                                            {row.form === 'sent' ? 'Renvoyer la fiche' : 'Envoyer la fiche'}
                                        </Button>
                                        <Button type="button" size="sm" variant="outline" onClick={() => showQr(row)}>
                                            QR code
                                        </Button>
                                    </>
                                )}
                                {canUpdate && !row.moved_to && (
                                    <Button type="button" size="sm" variant="ghost" onClick={() => remove(row)}>
                                        Retirer
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {qr && (
                <Dialog open onOpenChange={(o) => !o && setQr(null)}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Fiche de {qr.name}</DialogTitle>
                            <DialogDescription>Le candidat scanne ce QR code avec son téléphone pour remplir sa fiche.</DialogDescription>
                        </DialogHeader>
                        {qr.link ? (
                            <div className="grid justify-items-center gap-2 text-sm">
                                <div className="w-full max-w-xs [&>svg]:h-auto [&>svg]:w-full" dangerouslySetInnerHTML={{ __html: qr.link.svg }} />
                                <p className="text-muted-foreground break-all">{qr.link.url}</p>
                                <p className="text-muted-foreground">
                                    Lien personnel, valable jusqu'au{' '}
                                    {new Date(`${qr.link.expires_on}T00:00:00Z`).toLocaleDateString('fr-FR', { timeZone: 'UTC' })}.
                                </p>
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">{qr.error ?? 'Chargement…'}</p>
                        )}
                    </DialogContent>
                </Dialog>
            )}
        </section>
    );
}
