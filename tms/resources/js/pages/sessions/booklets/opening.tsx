import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { PenLine, Send, Stamp } from 'lucide-react';
import { useState } from 'react';

interface Signer {
    key: string;
    label: string;
    name: string | null;
    status: 'signed' | 'pending' | 'to_send';
    /** What prevents the sending (no name, no address). */
    missing: string | null;
}

interface Row {
    dossier_id: string;
    person_id: string;
    name: string;
    state: 'nothing' | 'to_send' | 'pending' | 'ready' | 'check' | 'visaed';
    warning: string | null;
    signers: Signer[];
}

interface Props {
    session: { id: string; label: string };
    rows: Row[];
}

const STATE = {
    nothing: 'Rien à signer',
    to_send: 'À envoyer',
    pending: 'En attente',
    ready: 'Signé, prêt à viser',
    check: 'Signé, à vérifier',
    visaed: 'Visé',
};
const SIGNER = { signed: 'signé', pending: 'lien envoyé', to_send: 'à envoyer' };

/** « Ouverture du groupe »: who has signed the opening of his booklet, sent, signed and visaed for the whole session. */
export default function GroupOpening({ session, rows }: Props) {
    const [busy, setBusy] = useState(false);
    const post = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const signers = rows.flatMap((r) => r.signers);
    const toSend = signers.filter((s) => s.status === 'to_send' && s.missing === null).length;
    const unsigned = signers.filter((s) => s.key === 'trainee' && s.status !== 'signed').length;
    const ready = rows.filter((r) => r.state === 'ready').length;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Livrets', href: `/livrets?session=${session.id}` },
                { title: 'Ouverture du groupe', href: route('sessions.booklets.group-opening', [session.id]) },
            ]}
        >
            <Head title="Ouverture du groupe" />
            <div className="flex max-w-5xl flex-col gap-6 p-4">
                <Heading title="Ouverture du groupe" description={session.label} />
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        className="h-11"
                        disabled={busy || toSend === 0}
                        onClick={() =>
                            window.confirm(`Envoyer ${toSend === 1 ? 'un lien' : `${toSend} liens`} par e-mail ?`) &&
                            post(route('sessions.booklets.group-opening.send', [session.id]))
                        }
                    >
                        <Send className="h-4 w-4" />
                        Envoyer à tous ({toSend})
                    </Button>
                    {unsigned > 0 && (
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('sessions.booklets.group-opening.signing', [session.id])}>
                                <PenLine className="h-4 w-4" />
                                Faire signer à la suite ({unsigned})
                            </Link>
                        </Button>
                    )}
                    <Button
                        className="h-11"
                        disabled={busy || ready === 0}
                        onClick={() => post(route('sessions.booklets.group-opening.visa', [session.id]))}
                    >
                        <Stamp className="h-4 w-4" />
                        {ready === 0 ? 'Aucune ouverture prête' : ready === 1 ? "Viser l'ouverture prête" : `Viser les ${ready} prêtes`}
                    </Button>
                </div>
                <p className="text-muted-foreground text-sm">
                    Les stagiaires en alternance n'apparaissent pas ici : leur ouverture, signée aussi par l'entreprise, se fait depuis leur livret.
                </p>

                {rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun livret à ouvrir pour cette session.</p>
                ) : (
                    <ul className="divide-y rounded-md border text-sm">
                        {rows.map((r) => (
                            <li key={`${r.dossier_id}-${r.person_id}`} className="grid gap-2 p-3 md:grid-cols-[1.2fr_1fr_2fr] md:items-center">
                                <Link
                                    href={`${route('sessions.booklets.show', [r.dossier_id, r.person_id])}?partie=${r.state === 'nothing' ? 'centre' : 'ouverture'}`}
                                    className="font-semibold hover:underline"
                                >
                                    {r.name}
                                </Link>
                                <span>
                                    <Badge variant={r.state === 'ready' ? 'default' : r.state === 'visaed' ? 'secondary' : 'outline'}>
                                        {STATE[r.state]}
                                    </Badge>
                                </span>
                                <ul className="grid gap-1">
                                    {r.warning && <li>{r.warning}</li>}
                                    {r.signers.map((s) => (
                                        <li key={s.key} className={s.status === 'signed' ? 'text-muted-foreground' : ''}>
                                            {s.label} : {SIGNER[s.status]}
                                            {s.status === 'to_send' && s.missing ? `. ${s.missing}` : ''}
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
