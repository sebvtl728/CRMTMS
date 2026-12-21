import InputError from '@/components/input-error';
import { OpeningDocuments, type OpeningDocument } from '@/components/sessions/opening-documents';
import SignaturePad from '@/components/signature-pad';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleAlert, FileDown } from 'lucide-react';
import { useState } from 'react';

type Mode = 'online' | 'on_site' | 'paper';

interface Signature {
    mode: Mode;
    at: string;
    title: string | null;
}

interface OpeningSigner {
    key: string;
    label: string;
    name: string | null;
    email: string | null;
    /** What prevents the sending (no name, no address). */
    missing: string | null;
    needs_title: boolean;
    status: 'signed' | 'pending' | 'to_send';
    signature: Signature | null;
    link: { email_status: 'pending' | 'sent' | 'failed'; sent_on: string | null; expires_on: string | null } | null;
    documents: OpeningDocument[];
    hash: string;
}

/** BookletOpening::state (server). */
export interface OpeningData {
    opened_on: string | null;
    template: string;
    /** False once the contract or the enrolment is gone: read only. */
    editable: boolean;
    /** What to know about an opening signed before the contract of alternance. */
    notice: string | null;
    can_refresh: boolean;
    checklist: { label: string; ok: boolean; url: string | null }[];
    signers: OpeningSigner[];
    /** Errors reported, those of a signer replaced since too. */
    notes: { id: string; label: string; name: string | null; text: string; at: string }[];
    former: ({ label: string; name: string | null } & Signature)[];
    visa: { by: string | null; at: string } | null;
    can_visa: boolean;
    archives: { at: string; url: string }[];
}

const MODE_LABEL: Record<Mode, string> = { online: 'Signé en ligne', on_site: 'Signé sur place', paper: 'Signé sur papier' };

function linkLabel(link: OpeningSigner['link']): string | null {
    if (!link) return null;
    if (link.email_status === 'failed') return "Lien non envoyé : l'envoi a échoué.";
    return link.sent_on ? `Lien envoyé le ${link.sent_on}, valable jusqu'au ${link.expires_on}.` : "Lien en cours d'envoi.";
}

/** The signer reads, ticks and signs on this screen. */
function OnSite({ ids, signer, onClose }: { ids: [string, string]; signer: OpeningSigner; onClose: () => void }) {
    const bag = `opening-${signer.key}`;
    const errors = ((usePage().props.errors as Record<string, unknown>)[bag] ?? {}) as Record<string, string | undefined>;
    const [approved, setApproved] = useState<string[]>([]);
    const [title, setTitle] = useState('');
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const ready = approved.length === signer.documents.length && drawing !== '' && (!signer.needs_title || title.trim() !== '');

    return (
        <div className="flex flex-col gap-4 border-t pt-3">
            <OpeningDocuments prefix={`onsite-${signer.key}`} documents={signer.documents} approved={approved} onApproved={setApproved} />
            <InputError message={errors.approved} />
            {signer.needs_title && (
                <div className="grid max-w-md gap-1">
                    <Label htmlFor={`title-${signer.key}`}>Fonction dans l'entreprise</Label>
                    <Input id={`title-${signer.key}`} maxLength={100} value={title} onChange={(e) => setTitle(e.target.value)} />
                    <InputError message={errors.title} />
                </div>
            )}
            <div className="grid max-w-xl gap-1">
                <Label htmlFor={`drawing-${signer.key}`}>Signature de {signer.name}</Label>
                <SignaturePad id={`drawing-${signer.key}`} onChange={setDrawing} invalid={!!errors.drawing} />
                <InputError message={errors.drawing} />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    disabled={busy || !ready}
                    onClick={() =>
                        router.post(
                            route('sessions.booklets.opening.sign', [...ids, signer.key]),
                            { approved, hash: signer.hash, title, drawing },
                            { preserveScroll: true, errorBag: bag, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                        )
                    }
                >
                    Enregistrer la signature
                </Button>
                <Button size="sm" variant="ghost" disabled={busy} onClick={onClose}>
                    Annuler
                </Button>
            </div>
        </div>
    );
}

function SignerCard({ ids, signer, editable }: { ids: [string, string]; signer: OpeningSigner; editable: boolean }) {
    const [signing, setSigning] = useState(false);
    const [busy, setBusy] = useState(false);
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const s = signer.signature;

    return (
        <li className="flex flex-col gap-2 rounded-md border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-sm font-semibold">
                    {signer.label} <span className="text-muted-foreground font-normal">- {signer.name ?? 'à indiquer'}</span>
                </h4>
                <Badge variant={signer.status === 'signed' ? 'secondary' : 'outline'}>
                    {signer.status === 'signed' ? 'Signé' : signer.status === 'pending' ? 'En attente' : 'À envoyer'}
                </Badge>
            </div>
            <p className="text-muted-foreground text-sm">{signer.documents.map((d) => d.title).join(', ')}</p>
            {s && (
                <p className="text-sm">
                    {MODE_LABEL[s.mode]} le {s.at}
                    {s.title ? ` (${s.title})` : ''}
                </p>
            )}
            {signer.missing && <p className="text-sm">{signer.missing}</p>}
            {linkLabel(signer.link) && <p className="text-muted-foreground text-xs">{linkLabel(signer.link)}</p>}
            {editable && signer.status !== 'signed' && !signing && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={busy || signer.missing !== null}
                        onClick={() => router.post(route('sessions.booklets.opening.send', ids), { signer: signer.key }, options)}
                    >
                        {signer.link ? 'Renvoyer le lien' : 'Envoyer le lien'}
                    </Button>
                    <Button size="sm" variant="outline" disabled={busy || signer.name === null} onClick={() => setSigning(true)}>
                        Faire signer sur place
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        disabled={busy || signer.name === null}
                        onClick={() =>
                            window.confirm(`Noter que ${signer.name} a signé sur papier ?`) &&
                            router.post(route('sessions.booklets.opening.paper', [...ids, signer.key]), {}, options)
                        }
                    >
                        Signé sur papier
                    </Button>
                </div>
            )}
            {signing && signer.status !== 'signed' && <OnSite ids={ids} signer={signer} onClose={() => setSigning(false)} />}
        </li>
    );
}

/**
 * The « Ouverture » sub-tab of a booklet: what is missing on
 * the fiches, who signs what and where each is, then the centre's visa, last.
 */
export function BookletOpening({ ids, opening, editable }: { ids: [string, string]; opening: OpeningData; editable: boolean }) {
    const [busy, setBusy] = useState(false);
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const waiting = opening.signers.filter((s) => s.status !== 'signed');
    const missing = opening.checklist.filter((c) => !c.ok);

    return (
        <div className="flex flex-col gap-4">
            {opening.notice && <p className="bg-muted rounded-md p-3 text-sm">{opening.notice}</p>}
            {!editable && <p className="text-muted-foreground text-sm">Ce livret n'est plus actif : l'ouverture reste lisible, rien ne part.</p>}
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-muted-foreground text-sm">
                    Modèle : {opening.template}
                    {opening.opened_on ? `, ouvert le ${opening.opened_on}` : ', pas encore envoyé'}
                </p>
                {editable && (
                    <div className="flex flex-wrap gap-2">
                        {opening.can_refresh && (
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => router.post(route('sessions.booklets.opening.refresh', ids), {}, options)}
                            >
                                Reprendre le modèle à jour
                            </Button>
                        )}
                        {waiting.length > 0 && (
                            <Button
                                size="sm"
                                disabled={busy || waiting.every((s) => s.missing !== null)}
                                onClick={() => router.post(route('sessions.booklets.opening.send', ids), {}, options)}
                            >
                                {opening.signers.some((s) => s.link || s.status === 'signed') ? 'Envoyer à ceux qui manquent' : "Envoyer l'ouverture"}
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {opening.notes.length > 0 && (
                <section className="flex flex-col gap-2" aria-label="Erreurs signalées">
                    {opening.notes.map((n) => (
                        <div key={n.id} className="bg-muted flex flex-wrap items-center justify-between gap-2 rounded-md p-3 text-sm">
                            <p className="whitespace-pre-line">
                                Erreur signalée le {n.at} par {n.name ?? 'un signataire'} ({n.label.toLowerCase()}) : {n.text}
                            </p>
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => router.delete(route('sessions.booklets.opening.note', [...ids, n.id]), options)}
                            >
                                Traité
                            </Button>
                        </div>
                    ))}
                </section>
            )}

            {waiting.length > 0 && (
                <section className="flex flex-col gap-2 rounded-md border p-3" aria-label="Informations à vérifier">
                    <h3 className="font-semibold">{missing.length === 0 ? 'Informations complètes' : 'Informations à compléter avant l’envoi'}</h3>
                    <ul className="flex flex-col gap-1 text-sm">
                        {opening.checklist.map((c) => (
                            <li key={c.label} className="flex items-center gap-2">
                                {c.ok ? (
                                    <CheckCircle2 className="text-muted-foreground h-4 w-4 shrink-0" aria-label="Renseigné" />
                                ) : (
                                    <CircleAlert className="text-destructive h-4 w-4 shrink-0" aria-label="Manquant" />
                                )}
                                {c.label}
                                {!c.ok && c.url && (
                                    <Link href={c.url} className="text-primary underline">
                                        Compléter
                                    </Link>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <ul className="flex flex-col gap-3">
                {opening.signers.map((s) => (
                    <SignerCard key={`${s.key}-${s.status}`} ids={ids} signer={s} editable={editable} />
                ))}
            </ul>
            {opening.former.length > 0 && (
                <section className="flex flex-col gap-1 text-sm">
                    <h3 className="font-semibold">Anciens signataires</h3>
                    {opening.former.map((f, i) => (
                        <p key={i} className="text-muted-foreground">
                            {f.label} : {f.name ?? 'personne anonymisée'}, {MODE_LABEL[f.mode].toLowerCase()} le {f.at}
                        </p>
                    ))}
                </section>
            )}

            <section className="flex flex-col gap-2 rounded-md border p-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="font-semibold">Visa du centre</h3>
                    {editable && (opening.can_visa || !opening.visa) && (
                        <Button
                            size="sm"
                            disabled={busy || !opening.can_visa}
                            onClick={() => router.post(route('sessions.booklets.opening.visa', ids), {}, options)}
                        >
                            Viser l'ouverture
                        </Button>
                    )}
                </div>
                <p className="text-muted-foreground text-sm">
                    {opening.visa
                        ? `Visé par ${opening.visa.by ?? 'un utilisateur'} le ${opening.visa.at}.${opening.can_visa ? ' Une signature est arrivée depuis : visez de nouveau.' : ''}`
                        : 'En dernier, quand tout le monde a signé : le PDF est archivé et chaque signataire reçoit sa copie par e-mail.'}
                </p>
                {opening.archives.map((a) => (
                    <a key={a.url} href={a.url} target="_blank" rel="noreferrer" className="text-primary flex items-center gap-2 text-sm underline">
                        <FileDown className="h-4 w-4" />
                        PDF signé du {a.at}
                    </a>
                ))}
            </section>
        </div>
    );
}
