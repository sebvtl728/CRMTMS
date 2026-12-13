import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { router } from '@inertiajs/react';
import { Clock, Eye, FileText, LoaderCircle, Send } from 'lucide-react';
import { useState } from 'react';

interface Doc {
    id: string;
    number: string;
    status: string;
    status_label: string;
    email_status: 'pending' | 'sent' | 'failed' | null;
}

interface Trainee {
    enrolment_id: string;
    name: string;
    left_on: string | null;
    documents: Record<string, Doc | null>;
}

interface Props {
    session_id: string;
    can_manage: boolean;
    types: { value: string; label: string }[];
    trainees: Trainee[];
    /** When the convocations leave by themselves (Administration › Automatismes), else null. */
    auto_convocation: string | null;
    /** Certificates issued and sent by themselves once the last month is closed. */
    auto_certificates?: boolean;
}

/** « Documents » of a session: convocations, attestations and certificates of each trainee, one by one or for all. */
export function SessionDocumentsBlock({ session_id, can_manage, types, trainees, auto_convocation, auto_certificates = false }: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const [asking, setAsking] = useState(false);
    const post = (url: string, type: string, key: string, then?: () => void) =>
        router.post(url, { type }, { preserveScroll: true, onStart: () => setBusy(key), onFinish: () => setBusy(null), onSuccess: then });
    // A planned automatic sending: « Émettre pour tous » asks first, so the two never collide.
    const planned = auto_convocation !== null && auto_convocation.startsWith('Envoi automatique');
    // The documents that leave by themselves (Administration › Automatismes).
    // The entry attestation (Marchés M5) is never automatic.
    const isAuto = (type: string) =>
        type === 'convocation'
            ? auto_convocation !== null && !auto_convocation.startsWith('Trop tard')
            : type !== 'entry_certificate' && auto_certificates;
    const waitingConfirmation = auto_convocation !== null && auto_convocation.includes('une fois la session confirmée');
    const issue = (type: string) => {
        if (type === 'convocation' && planned) {
            setAsking(true);
            return;
        }
        post(`/sessions/${session_id}/documents`, type, `issue-${type}`);
    };
    // « Envoyer à tous »: says how many trainees receive it, first.
    const sendAll = (type: string, label: string) => {
        const n = trainees.filter((tr) => {
            const doc = tr.documents[type];
            return doc !== null && doc.status === 'issued' && (doc.email_status === null || doc.email_status === 'failed');
        }).length;
        if (n === 0) {
            window.alert(`Aucun document « ${label} » émis à envoyer : émettez-les d'abord.`);
            return;
        }
        if (window.confirm(`Envoyer « ${label} » par e-mail à ${n} stagiaire${n > 1 ? 's' : ''} ?`)) {
            post(`/sessions/${session_id}/documents/send`, type, `send-${type}`);
        }
    };
    // « Émettre et envoyer à tous »: one click (and one confirmation) instead of two buttons.
    const issueAndSendAll = (type: string, label: string) => {
        if (type === 'convocation' && planned) {
            setAsking(true);
            return;
        }
        const n = trainees.filter((tr) => tr.documents[type]?.email_status !== 'sent').length;
        if (n === 0) {
            window.alert(`« ${label} » : tous les stagiaires l'ont déjà reçu.`);
            return;
        }
        if (window.confirm(`Émettre « ${label} » et l'envoyer par e-mail à ${n} stagiaire${n > 1 ? 's' : ''} ?`)) {
            post(`/sessions/${session_id}/documents`, type, `issue-${type}`, () =>
                post(`/sessions/${session_id}/documents/send`, type, `send-${type}`),
            );
        }
    };
    const issueAndSendNow = () => {
        setAsking(false);
        post(`/sessions/${session_id}/documents`, 'convocation', 'issue-convocation', () =>
            post(`/sessions/${session_id}/documents/send`, 'convocation', 'send-convocation'),
        );
    };

    return (
        <div className="grid gap-3">
            <div className="grid gap-2 sm:grid-cols-3">
                {types.map((t) => {
                    const auto = isAuto(t.value);
                    const docs = trainees.map((tr) => tr.documents[t.value]).filter((d): d is Doc => d !== null && d.status !== 'cancelled');
                    const sent = docs.filter((d) => d.email_status === 'sent').length;
                    const buttons = (
                        <div className="flex flex-wrap gap-1">
                            <Button size="sm" disabled={busy !== null} onClick={() => issueAndSendAll(t.value, t.label)}>
                                {busy !== null && busy.endsWith(`-${t.value}`) ? (
                                    <LoaderCircle className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Send className="h-4 w-4" />
                                )}
                                Émettre et envoyer à tous
                            </Button>
                            <Button size="sm" variant="ghost" disabled={busy !== null} onClick={() => issue(t.value)}>
                                <FileText className="h-4 w-4" />
                                Émettre sans envoyer
                            </Button>
                            {docs.length > sent && (
                                <Button size="sm" variant="ghost" disabled={busy !== null} onClick={() => sendAll(t.value, t.label)}>
                                    <Send className="h-4 w-4" />
                                    Envoyer les émis
                                </Button>
                            )}
                        </div>
                    );
                    return (
                        <div key={t.value} className="grid content-start gap-2 rounded-md border p-2">
                            <div className="flex flex-wrap items-center justify-between gap-1">
                                <span className="text-sm font-medium">{t.label}</span>
                                {auto ? <Badge variant="secondary">Automatique</Badge> : <Badge variant="outline">À faire à la main</Badge>}
                            </div>
                            <p className="text-xs tabular-nums">
                                {docs.length}/{trainees.length} émis · {sent} envoyé{sent > 1 ? 's' : ''}
                            </p>
                            <p className="text-muted-foreground flex items-start gap-1 text-xs">
                                {auto && <Clock className="mt-0.5 h-3 w-3 shrink-0" />}
                                {auto
                                    ? t.value === 'convocation'
                                        ? `${auto_convocation} ${waitingConfirmation ? 'Pensez à confirmer la session.' : "Vous n'avez rien à faire."}`
                                        : "Émis et envoyés tout seuls le dernier jour à 13 h 30 (après-midi comptée), sinon après la clôture du mois de fin. Vous n'avez rien à faire."
                                    : t.value === 'convocation'
                                      ? (auto_convocation ?? 'Émettez puis envoyez les convocations avant le début de la formation.')
                                      : t.value === 'entry_certificate'
                                        ? "Une fois le stagiaire entré (stagiaires orientés d'un marché) : émettez puis envoyez."
                                        : 'À la fin de la formation (mois clôturé) : émettez puis envoyez.'}
                            </p>
                            {can_manage &&
                                (auto ? (
                                    <details className="text-xs">
                                        <summary className="cursor-pointer font-medium">Émettre ou envoyer à la main</summary>
                                        <p className="mt-1 text-amber-700 dark:text-amber-400">
                                            Inutile en temps normal : ils partent seuls. Seulement pour les envoyer plus tôt.
                                        </p>
                                        <div className="mt-2">{buttons}</div>
                                    </details>
                                ) : (
                                    buttons
                                ))}
                        </div>
                    );
                })}
            </div>
            {can_manage && (
                <p className="text-muted-foreground text-xs">
                    <strong>Émettre</strong> crée le document avec son numéro définitif (il ne se modifie plus : une erreur se corrige en l'annulant)
                    ; <strong>Émettre et envoyer</strong> l'adresse aussitôt par e-mail à chaque stagiaire.
                </p>
            )}
            <div className="overflow-x-auto rounded-md border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left">
                        <tr>
                            <th className="p-2 font-medium">Stagiaire</th>
                            {types.map((t) => (
                                <th key={t.value} className="p-2 font-medium">
                                    {t.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {trainees.map((tr) => (
                            <tr key={tr.enrolment_id} className="border-t">
                                <td className="p-2">
                                    {tr.name}
                                    {tr.left_on && <span className="text-muted-foreground text-xs"> (sorti)</span>}
                                </td>
                                {types.map((t) => {
                                    const doc = tr.documents[t.value];
                                    return (
                                        <td key={t.value} className="p-2">
                                            {doc ? (
                                                <div className="flex flex-wrap items-center gap-1">
                                                    <a
                                                        href={`/documents/${doc.id}/pdf?apercu=1`}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className="inline-flex items-center gap-1 underline"
                                                    >
                                                        <Eye className="h-3.5 w-3.5" />
                                                        {doc.number}
                                                    </a>
                                                    <Badge variant="secondary">
                                                        {doc.email_status === 'failed' ? 'Échec de l’envoi' : doc.status_label}
                                                    </Badge>
                                                </div>
                                            ) : isAuto(t.value) ? (
                                                <span className="text-muted-foreground text-xs">Partira seul</span>
                                            ) : can_manage ? (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled={busy !== null}
                                                    onClick={() =>
                                                        post(`/enrolments/${tr.enrolment_id}/documents`, t.value, `${tr.enrolment_id}-${t.value}`)
                                                    }
                                                >
                                                    Émettre
                                                </Button>
                                            ) : (
                                                <span className="text-muted-foreground">-</span>
                                            )}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="text-muted-foreground text-xs">
                L’attestation et le certificat s’émettent à la fin de la formation (ou à la sortie du stagiaire) ; « Émettre et envoyer à tous »
                n’envoie que les documents émis et pas encore envoyés, aux stagiaires qui ont une adresse e-mail.
            </p>
            <Dialog open={asking} onOpenChange={setAsking}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Les convocations partent toutes seules</DialogTitle>
                        <DialogDescription>
                            {auto_convocation} Vous n'avez rien à faire : chaque stagiaire la recevra par e-mail. Vous pouvez aussi les envoyer tout
                            de suite.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setAsking(false)}>
                            Laisser l'envoi automatique
                        </Button>
                        <Button onClick={issueAndSendNow}>
                            <Send className="h-4 w-4" />
                            Émettre et envoyer maintenant
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
