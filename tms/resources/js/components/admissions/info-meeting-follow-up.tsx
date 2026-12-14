import { type RegistrationRow } from '@/components/admissions/info-meeting-registrations';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDate, formatDateTime } from '@/lib/crm';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

export interface FollowUpMeeting {
    id: string;
    label: string;
}

/** Stage of a present candidate, in the order of the path: test, then interview. */
const GROUPS: { key: string; title: string; stages: string[]; hint: (r: RegistrationRow) => string | null }[] = [
    { key: 'to_send', title: 'Test à envoyer', stages: ['identified'], hint: () => null },
    { key: 'waiting', title: 'Test en attente', stages: ['positioning_sent'], hint: (r) => `envoyé le ${formatDate(r.positioning_sent_on)}` },
    { key: 'to_grade', title: 'Test à corriger', stages: ['positioning_received'], hint: (r) => `reçu le ${formatDate(r.positioning_received_on)}` },
    {
        key: 'interview',
        title: 'Entretien à faire',
        stages: ['interview'],
        hint: (r) => (r.interview_at ? `entretien le ${formatDateTime(r.interview_at.replace(' ', 'T'))}` : 'date à fixer'),
    },
    { key: 'done', title: 'Terminé', stages: ['admitted', 'rejected', 'withdrawn'], hint: (r) => STAGE_DONE[r.stage] ?? null },
];

const STAGE_DONE: Record<string, string> = { admitted: 'admis', rejected: 'non retenu', withdrawn: 'désisté' };

/**
 * « Suite de l'info collective »: from the meeting day on, the present go
 * on to the positioning test then the interview (grouped by stage), the
 * absent are moved to another meeting or reminded by e-mail.
 */
export function InfoMeetingFollowUp({
    meetingId,
    rows,
    meetings,
    pathways,
}: {
    meetingId: string;
    rows: RegistrationRow[];
    meetings: FollowUpMeeting[];
    pathways: { value: string; label: string }[];
}) {
    const base = `/admissions/infos-collectives/${meetingId}`;
    const current = rows.filter((r) => r.moved_to === null);
    const present = current.filter((r) => r.attendance === 'present');
    const absent = current.filter((r) => r.attendance === 'absent');
    const unmarked = current.filter((r) => r.attendance === null).length;
    const [move, setMove] = useState<{ row: RegistrationRow | null; to: string } | null>(null);

    const sendTests = () => {
        if (window.confirm('Envoyer le test de positionnement à chaque présent dont le test n’est pas encore parti ?')) {
            router.post(`${base}/follow-up/tests`, {}, { preserveScroll: true });
        }
    };
    const setPathway = (row: RegistrationRow, pathway: string) =>
        router.post(`${base}/registrations/${row.candidature_id}/pathway`, { pathway }, { preserveScroll: true });
    const remind = (row: RegistrationRow) => router.post(`${base}/registrations/${row.candidature_id}/remind`, {}, { preserveScroll: true });
    const remindAll = () => {
        if (window.confirm('Envoyer une relance par e-mail à chaque absent pas encore relancé ?')) {
            router.post(`${base}/absents/remind`, {}, { preserveScroll: true });
        }
    };
    const confirmMove = () => {
        if (!move?.to) return;
        const url = move.row ? `${base}/registrations/${move.row.candidature_id}/move` : `${base}/absents/move`;
        router.post(url, { info_meeting_id: move.to }, { preserveScroll: true, onSuccess: () => setMove(null) });
    };

    return (
        <section className="grid gap-4 rounded-xl border p-4" aria-labelledby="follow-up-title">
            <h2 id="follow-up-title" className="text-sm font-semibold">
                Suite de l'info collective
            </h2>
            {unmarked > 0 && (
                <p className="text-muted-foreground text-sm">
                    {unmarked} inscrit(s) sans présence notée : notez-la dans la liste des inscrits pour les classer ici.
                </p>
            )}

            <div className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="text-sm font-semibold">Présents ({present.length})</h3>
                    {present.some((r) => r.stage === 'identified') && (
                        <Button type="button" size="sm" onClick={sendTests}>
                            Envoyer le test à tous
                        </Button>
                    )}
                </div>
                {present.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun présent noté.</p>
                ) : (
                    GROUPS.map((group) => {
                        const items = present.filter((r) => group.stages.includes(r.stage));
                        if (items.length === 0) return null;

                        return (
                            <div key={group.key} className="grid gap-1">
                                <h4 className="text-muted-foreground text-xs font-semibold">
                                    {group.title} ({items.length})
                                </h4>
                                <ul className="divide-y text-sm">
                                    {items.map((r) => (
                                        <li key={r.candidature_id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <span>
                                                <Link href={r.url} className="text-primary font-medium hover:underline">
                                                    {r.name}
                                                </Link>
                                                <span className="text-muted-foreground">
                                                    {r.training ? ` · ${r.training}` : ''}
                                                    {group.hint(r) ? ` · ${group.hint(r)}` : ''}
                                                </span>
                                            </span>
                                            {group.key === 'to_send' && r.pathway === null ? (
                                                <div className="flex flex-wrap items-center gap-2" role="group" aria-label={`Parcours de ${r.name}`}>
                                                    <span className="text-muted-foreground">Parcours à choisir :</span>
                                                    {pathways.map((p) => (
                                                        <Button
                                                            key={p.value}
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => setPathway(r, p.value)}
                                                        >
                                                            {p.label}
                                                        </Button>
                                                    ))}
                                                </div>
                                            ) : (
                                                group.key !== 'done' &&
                                                group.key !== 'waiting' && (
                                                    <Button type="button" size="sm" variant="outline" asChild>
                                                        <Link href={r.url}>
                                                            {group.key === 'to_send'
                                                                ? 'Envoyer le test'
                                                                : group.key === 'to_grade'
                                                                  ? 'Corriger'
                                                                  : 'Ouvrir'}
                                                        </Link>
                                                    </Button>
                                                )
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        );
                    })
                )}
            </div>

            <div className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="text-sm font-semibold">Absents ({absent.length})</h3>
                    {absent.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={meetings.length === 0}
                                onClick={() => setMove({ row: null, to: '' })}
                            >
                                Réinscrire tous
                            </Button>
                            <Button type="button" size="sm" variant="outline" onClick={remindAll}>
                                Relancer tous
                            </Button>
                        </div>
                    )}
                </div>
                {absent.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun absent à suivre.</p>
                ) : (
                    <ul className="divide-y text-sm">
                        {absent.map((r) => (
                            <li key={r.candidature_id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    <Link href={r.url} className="text-primary font-medium hover:underline">
                                        {r.name}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {r.training ? ` · ${r.training}` : ''}
                                        {r.reminded_at
                                            ? ` · relancé le ${formatDate(r.reminded_at)}${r.reminder_status === 'failed' ? ' (échec de l’envoi)' : ''}`
                                            : ''}
                                    </span>
                                </span>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={meetings.length === 0}
                                        title={meetings.length === 0 ? 'Aucune info collective à venir pour cette formation.' : undefined}
                                        onClick={() => setMove({ row: r, to: '' })}
                                    >
                                        Réinscrire
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={!r.has_email}
                                        title={r.has_email ? undefined : "Pas d'adresse e-mail : relancez-le par téléphone."}
                                        onClick={() => remind(r)}
                                    >
                                        {r.reminded_at ? 'Relancer à nouveau' : 'Relancer'}
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {move && (
                <Dialog open onOpenChange={(o) => !o && setMove(null)}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>{move.row ? `Réinscrire ${move.row.name}` : 'Réinscrire tous les absents'}</DialogTitle>
                            <DialogDescription>
                                Le candidat passe dans les inscrits de l'info collective choisie ; celle-ci le garde comme absent dans son bilan.
                            </DialogDescription>
                        </DialogHeader>
                        <Select value={move.to} onValueChange={(to) => setMove({ ...move, to })}>
                            <SelectTrigger aria-label="Info collective">
                                <SelectValue placeholder="Choisir une info collective à venir" />
                            </SelectTrigger>
                            <SelectContent>
                                {meetings.map((m) => (
                                    <SelectItem key={m.id} value={m.id}>
                                        {m.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <DialogFooter>
                            <Button type="button" disabled={!move.to} onClick={confirmMove}>
                                Réinscrire
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </section>
    );
}
