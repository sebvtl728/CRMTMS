import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { formatDateTime, formatDay, formatSize } from '@/lib/crm';
import { sendJson } from '@/lib/sessions';
import { AlertTriangle, Check, CircleAlert, Download, LoaderCircle, Minus } from 'lucide-react';
import { useEffect, useState, type MouseEvent, type ReactNode } from 'react';

type State = 'present' | 'partial' | 'missing' | 'na' | 'hidden' | 'outside';

interface Family {
    key: string;
    title: string;
    state: State;
    state_label: string;
    text: string;
    href: string | null;
    indicators: string[];
    optional: boolean;
}

/** Server side: Sessions\Archive\SessionArchives::panel. */
interface ArchivePanel {
    opens_on: string | null;
    families: Family[];
    archive: {
        id: string;
        status: 'pending' | 'ready' | 'failed';
        with_proofs: boolean;
        size: number | null;
        made_at: string;
        expires_at: string;
    } | null;
}

const POLL_MS = 3000;

const STATES: Record<State, { icon: ReactNode; className: string }> = {
    present: { icon: <Check className="h-4 w-4" />, className: 'text-green-700 dark:text-green-400' },
    partial: { icon: <CircleAlert className="h-4 w-4" />, className: 'text-amber-700 dark:text-amber-400' },
    missing: { icon: <AlertTriangle className="h-4 w-4" />, className: 'text-amber-700 dark:text-amber-400' },
    na: { icon: <Minus className="h-4 w-4" />, className: 'text-muted-foreground' },
    hidden: { icon: <Minus className="h-4 w-4" />, className: 'text-muted-foreground' },
    outside: { icon: <Minus className="h-4 w-4" />, className: 'text-muted-foreground' },
};

function StateLabel({ family }: { family: Family }) {
    const { icon, className } = STATES[family.state];

    return (
        <span className={`inline-flex shrink-0 items-center gap-1 text-xs ${className}`}>
            <span aria-hidden="true">{icon}</span>
            {family.state_label}
        </span>
    );
}

/**
 * « Archive de la session », under the cards of the « Synthèse »: what is
 * still to complete (each line leads there), then the ZIP, built in the
 * background and polled.
 */
export function SessionArchive({ sessionId, onOpen }: { sessionId: string; onOpen: (step: string, anchor: string | null) => void }) {
    const url = `/sessions/${sessionId}/archive`;
    const [panel, setPanel] = useState<ArchivePanel | null>(null);
    const [withProofs, setWithProofs] = useState(false);
    const [asking, setAsking] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const pending = panel?.archive?.status === 'pending';

    useEffect(() => {
        let live = true;
        const load = () =>
            sendJson<ArchivePanel>('GET', url).then((answer) => {
                if (!live) return;
                if (answer.ok) setPanel(answer.data);
                else setError(answer.message);
            });
        if (!pending) {
            void load();
            return () => {
                live = false;
            };
        }
        const timer = setInterval(() => void load(), POLL_MS);
        return () => {
            live = false;
            clearInterval(timer);
        };
    }, [url, pending]);

    const prepare = async () => {
        setAsking(true);
        setError(null);
        const answer = await sendJson<ArchivePanel>('POST', url, { with_proofs: withProofs });
        setAsking(false);
        if (answer.ok) setPanel(answer.data);
        else setError(answer.message);
    };

    /** A link to a step of this page switches it without reloading. */
    const follow = (href: string) => (e: MouseEvent<HTMLAnchorElement>) => {
        const step = /^\?etape=([a-z]+)(?:#(.+))?$/.exec(href);
        if (!step || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        onOpen(step[1], step[2] ?? null);
    };

    const todo = panel?.families.filter((f) => f.state === 'missing' || f.state === 'partial') ?? [];
    const others = panel?.families.filter((f) => !todo.includes(f)) ?? [];
    const archive = panel?.archive ?? null;

    return (
        <section aria-labelledby="archive-title" className="bg-muted grid gap-4 rounded-lg p-5">
            <div className="grid gap-1">
                <h2 id="archive-title" className="text-sm font-semibold">
                    Archive de la session
                </h2>
                <p className="text-muted-foreground text-sm">
                    {panel?.opens_on
                        ? `Se prépare à partir du dernier jour, le ${formatDay(panel.opens_on)}.`
                        : "Toutes les pièces de la session dans un seul fichier, avec un sommaire, pour préparer l'audit Qualiopi."}
                </p>
            </div>

            {panel === null && error === null && (
                <p role="status" className="text-muted-foreground flex items-center gap-2 text-sm">
                    <LoaderCircle className="h-4 w-4 animate-spin" aria-hidden="true" />
                    Contrôle des pièces…
                </p>
            )}

            {panel !== null && panel.opens_on === null && (
                <>
                    {todo.length === 0 ? (
                        <p className="text-sm">Rien à compléter parmi les pièces suivies ici.</p>
                    ) : (
                        <div className="grid gap-2">
                            <h3 className="text-sm">À compléter ({todo.length})</h3>
                            <ul className="divide-border bg-background divide-y rounded-lg px-4">
                                {todo.map((f) => (
                                    <li key={f.key} data-state={f.state} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                                        <div className="min-w-0 flex-1 basis-60">
                                            <p className="text-sm font-semibold">{f.title}</p>
                                            <p className="text-muted-foreground text-sm">{f.text}</p>
                                        </div>
                                        <StateLabel family={f} />
                                        {f.href && (
                                            <a href={f.href} onClick={follow(f.href)} className="text-primary text-sm hover:underline">
                                                Compléter<span className="sr-only"> : {f.title}</span>
                                            </a>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {others.length > 0 && (
                        <details className="text-sm">
                            <summary className="text-primary cursor-pointer">Voir les autres pièces ({others.length})</summary>
                            <ul className="divide-border bg-background mt-2 divide-y rounded-lg px-4">
                                {others.map((f) => (
                                    <li key={f.key} data-state={f.state} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                                        <div className="min-w-0 flex-1 basis-60">
                                            <p className="text-sm">{f.title}</p>
                                            <p className="text-muted-foreground text-sm">{f.text}</p>
                                        </div>
                                        <StateLabel family={f} />
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}

                    <div className="grid gap-3">
                        {panel.families.some((f) => f.optional) && (
                            <div className="flex items-start gap-2">
                                <Checkbox
                                    id="with_proofs"
                                    checked={withProofs}
                                    disabled={pending}
                                    onCheckedChange={(checked) => setWithProofs(checked === true)}
                                />
                                <Label htmlFor="with_proofs" className="leading-snug font-normal">
                                    Joindre les justificatifs d'absence (ils peuvent contenir des données de santé)
                                </Label>
                            </div>
                        )}
                        <div className="flex flex-wrap items-center gap-3">
                            {archive?.status === 'ready' && (
                                <Button asChild>
                                    <a href={`${url}/${archive.id}`} download>
                                        <Download className="h-4 w-4" />
                                        Télécharger l'archive
                                    </a>
                                </Button>
                            )}
                            <Button variant={archive?.status === 'ready' ? 'outline' : 'default'} onClick={prepare} disabled={asking || pending}>
                                {(asking || pending) && <LoaderCircle className="h-4 w-4 animate-spin" />}
                                {pending ? 'Préparation en cours…' : archive?.status === 'ready' ? 'Préparer à nouveau' : "Préparer l'archive"}
                            </Button>
                        </div>
                        <p role="status" className="text-muted-foreground text-sm empty:hidden">
                            {pending && 'Vous pouvez quitter la page : le fichier vous attendra ici.'}
                            {archive?.status === 'ready' &&
                                `Préparée le ${formatDateTime(archive.made_at)} (${formatSize(archive.size)}), gardée jusqu'au ${formatDateTime(archive.expires_at)}.`}
                            {archive?.status === 'failed' && "La préparation n'a pas abouti. Réessayez ; si cela continue, prévenez l'assistance."}
                        </p>
                    </div>
                </>
            )}

            {error && (
                <p role="alert" className="text-destructive text-sm">
                    {error}
                </p>
            )}
        </section>
    );
}
