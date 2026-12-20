import InputError from '@/components/input-error';
import { CodeSignature } from '@/components/public/code-signature';
import { textareaClass } from '@/components/sessions/booklet-types';
import { OpeningDocuments, type OpeningDocument } from '@/components/sessions/opening-documents';
import { PublicBookletShell as Shell } from '@/components/sessions/public-booklet-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { sendJson, type JsonAnswer } from '@/lib/sessions';
import { router } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useState } from 'react';

interface OpenProps {
    state: 'open';
    role: string;
    organisme: string;
    name: string | null;
    expires_on: string;
    information: { title: string; rows: { label: string; value: string }[] }[];
    documents: OpeningDocument[];
    hash: string;
    needs_title: boolean;
    /** An error was already reported by this link. */
    reported: boolean;
    code_url: string;
    sign_url: string;
    note_url: string;
}

const TITLE = "Livret d'apprentissage : ouverture";

/** The opening of the apprenticeship booklet for one signer: check, read, sign once (no account). */
export default function PublicBookletOpening(props: OpenProps | { state: 'invalid' }) {
    if (props.state !== 'open') {
        return (
            <Shell title={TITLE}>
                <p className="rounded-md border p-4 text-sm">
                    Ce lien n'est pas valable : il a expiré, vous avez déjà signé ou le lien a été renouvelé. Demandez-en un nouveau au centre de
                    formation.
                </p>
            </Shell>
        );
    }

    return <Open {...props} />;
}

function Open(p: OpenProps) {
    const [approved, setApproved] = useState<string[]>([]);
    const [title, setTitle] = useState('');
    const [codeSent, setCodeSent] = useState(false);
    const [code, setCode] = useState('');
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});
    const [done, setDone] = useState(false);
    const [reporting, setReporting] = useState(false);
    const [note, setNote] = useState('');
    const [reported, setReported] = useState(p.reported);

    const call = async (url: string, body: unknown, onOk: () => void) => {
        setBusy(true);
        try {
            const answer: JsonAnswer<unknown> = await sendJson('POST', url, body);
            if (answer.ok) {
                setErrors({});
                onOk();
            } else if (answer.status === 404) router.reload();
            else setErrors({ ...answer.errors, general: Object.keys(answer.errors).length > 0 ? undefined : (answer.message ?? undefined) });
        } catch {
            setErrors({ general: 'Connexion impossible : réessayez dans un instant.' });
        } finally {
            setBusy(false);
        }
    };

    const subtitle = [p.organisme, p.name, p.role.toLowerCase()].filter(Boolean).join(' · ');
    if (done) {
        return (
            <Shell title={TITLE} subtitle={subtitle}>
                <p className="flex items-center gap-2 rounded-md border p-4 text-sm" role="status">
                    <CheckCircle2 className="text-primary h-5 w-5 shrink-0" />
                    Merci, vos documents sont signés. Vous recevrez votre copie par e-mail quand tout le monde aura signé.
                </p>
            </Shell>
        );
    }
    const allRead = approved.length === p.documents.length;

    return (
        <Shell title={TITLE} subtitle={subtitle}>
            <p className="text-muted-foreground text-sm">
                Vérifiez vos informations, lisez chaque document, puis signez une seule fois. Lien valable jusqu'au {p.expires_on}.
            </p>

            <section className="flex flex-col gap-4 rounded-md border p-4">
                <h2 className="font-semibold">1. Vérifier les informations</h2>
                {p.information.map((block) => (
                    <div key={block.title} className="grid gap-1">
                        <h3 className="text-sm font-semibold">{block.title}</h3>
                        <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[12rem_1fr]">
                            {block.rows.map((r) => (
                                <div key={r.label} className="contents">
                                    <dt className="text-muted-foreground">{r.label}</dt>
                                    <dd>{r.value}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                ))}
                {reported ? (
                    <p className="text-sm" role="status">
                        Votre remarque est transmise au centre de formation. Vous pouvez attendre sa correction ou signer dès maintenant.
                    </p>
                ) : reporting ? (
                    <div className="grid gap-2">
                        <Label htmlFor="note">Qu'est-ce qui est faux ?</Label>
                        <textarea
                            id="note"
                            rows={3}
                            maxLength={1000}
                            className={textareaClass}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                        <InputError message={errors.note} />
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                disabled={busy || note.trim() === ''}
                                onClick={() => void call(p.note_url, { note }, () => setReported(true))}
                            >
                                Envoyer au centre
                            </Button>
                            <Button size="sm" variant="ghost" onClick={() => setReporting(false)}>
                                Annuler
                            </Button>
                        </div>
                    </div>
                ) : (
                    <Button size="sm" variant="outline" className="self-start justify-self-start" onClick={() => setReporting(true)}>
                        Signaler une erreur
                    </Button>
                )}
            </section>

            <div className="flex flex-col gap-3">
                <h2 className="font-semibold">2. Lire les documents</h2>
                <OpeningDocuments prefix="document" documents={p.documents} approved={approved} onApproved={setApproved} />
                <InputError message={errors.approved} />
            </div>

            {p.needs_title && (
                <div className="grid max-w-md gap-1">
                    <Label htmlFor="title">Votre fonction dans l'entreprise</Label>
                    <Input id="title" maxLength={100} value={title} onChange={(e) => setTitle(e.target.value)} />
                    <InputError message={errors.title} />
                </div>
            )}

            {allRead ? (
                <CodeSignature
                    codeSent={codeSent}
                    code={code}
                    drawing={drawing}
                    busy={busy}
                    errors={errors}
                    signLabel="Signer mes documents"
                    onCode={setCode}
                    onDrawing={setDrawing}
                    onAskCode={() => void call(p.code_url, undefined, () => setCodeSent(true))}
                    onSign={() => void call(p.sign_url, { approved, hash: p.hash, title, code, drawing }, () => setDone(true))}
                />
            ) : (
                <p className="text-muted-foreground rounded-md border p-4 text-sm">
                    3. Pour signer, cochez d'abord « J'ai lu et j'approuve » sous chaque document ({approved.length} sur {p.documents.length}).
                </p>
            )}
        </Shell>
    );
}
