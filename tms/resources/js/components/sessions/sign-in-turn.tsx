import InputError from '@/components/input-error';
import { PublicBookletShell as Shell } from '@/components/sessions/public-booklet-shell';
import { Button } from '@/components/ui/button';
import { type JsonAnswer } from '@/lib/sessions';
import { Link } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle } from 'lucide-react';
import { useState, type ReactNode } from 'react';

export interface Waiting {
    dossier_id: string;
    person_id: string;
    name: string;
}

export const OFFLINE = 'Connexion impossible : réessayez dans un instant.';

/**
 * « Faire signer à la suite »: the tablet goes from one trainee to the next.
 * Between two, the screen shows a name only; what a trainee signs is fetched
 * on his turn (`load`) and dropped as soon as he has signed.
 */
export function SignInTurn<T>({
    title,
    subtitle,
    waiting,
    load,
    thanksLabel,
    doneLabel,
    back,
    children,
}: {
    title: string;
    subtitle: string;
    waiting: Waiting[];
    load: (person: Waiting) => Promise<JsonAnswer<T>>;
    thanksLabel: string;
    /** How many were signed, at the end. */
    doneLabel: (signed: number) => string;
    back: { href: string; label: string };
    children: (turn: { person: Waiting; data: T; reread: () => Promise<void>; next: (signed: boolean) => void }) => ReactNode;
}) {
    const [at, setAt] = useState(0);
    const [data, setData] = useState<T | null>(null);
    const [thanks, setThanks] = useState(false);
    const [signed, setSigned] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const person: Waiting | undefined = waiting[at];

    const read = async () => {
        if (!person) return;
        setBusy(true);
        setError(null);
        try {
            const answer = await load(person);
            if (answer.ok && answer.data) {
                setThanks(false);
                setData(answer.data);
            } else setError(answer.message);
        } catch {
            setError(OFFLINE);
        } finally {
            setBusy(false);
        }
    };
    const next = (done: boolean) => {
        setData(null);
        setError(null);
        setThanks(done);
        if (done) setSigned(signed + 1);
        setAt(at + 1);
        window.scrollTo(0, 0);
    };

    return (
        <Shell title={title} subtitle={subtitle}>
            {data && person ? (
                children({ person, data, reread: read, next })
            ) : (
                <section className="flex flex-col items-start gap-4 rounded-md border p-6">
                    {thanks && (
                        <p role="status" className="flex items-center gap-2">
                            <CheckCircle2 className="h-5 w-5" aria-hidden />
                            {thanksLabel}
                        </p>
                    )}
                    {person ? (
                        <>
                            <p className="text-lg">Passez la tablette à {person.name}.</p>
                            <InputError message={error ?? undefined} />
                            <div className="flex flex-wrap gap-2">
                                <Button className="h-11" disabled={busy} onClick={() => void read()}>
                                    {busy && <LoaderCircle className="h-4 w-4 animate-spin" />}
                                    Je suis {person.name}
                                </Button>
                                <Button className="h-11" variant="outline" disabled={busy} onClick={() => next(false)}>
                                    Passer au suivant
                                </Button>
                            </div>
                            <p className="text-muted-foreground text-sm">
                                {at + 1} sur {waiting.length}
                            </p>
                        </>
                    ) : (
                        <p>{signed === 0 ? 'Plus personne à faire signer.' : doneLabel(signed)} Rendez la tablette au formateur.</p>
                    )}
                    <Button asChild variant="outline" className="h-11">
                        <Link href={back.href}>{back.label}</Link>
                    </Button>
                </section>
            )}
        </Shell>
    );
}
