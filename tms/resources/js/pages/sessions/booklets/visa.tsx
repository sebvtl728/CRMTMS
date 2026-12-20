import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDay } from '@/lib/crm';
import { Head, Link, router } from '@inertiajs/react';
import { PenLine, Stamp } from 'lucide-react';
import { useState } from 'react';

interface Row {
    dossier_id: string;
    person_id: string;
    name: string;
    /** Séances complete (attendance, and work when present), of those already held. */
    complete: number;
    total: number;
    signed: 'on_site' | 'online' | 'paper' | null;
    signed_at: string | null;
    visa: { by: string | null; at: string } | null;
    last: string | null;
    state: 'visaed' | 'future' | 'incomplete' | 'to_sign' | 'ready';
    missing: { date: string; module: string; trainer: string | null; what: 'work' | 'attendance' }[];
}

interface Props {
    session: { id: string; label: string };
    month: string;
    month_label: string;
    months: { value: string; label: string; href: string }[];
    rows: Row[];
}

const SIGNED = { on_site: 'Signé sur place', online: 'Signé en ligne', paper: 'Signé sur papier' };

/** « Viser le mois »: the centre pages of a group, the ready ones visaed at once. */
export default function GroupVisa({ session, month, month_label, months, rows }: Props) {
    const [busy, setBusy] = useState(false);
    const ready = rows.filter((r) => r.state === 'ready').length;
    const unsigned = rows.filter((r) => r.signed === null && r.state !== 'future').length;
    const post = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    const visaOne = (r: Row) => {
        const why = [
            r.signed === null && "l'apprenant n'a pas signé",
            r.missing.length > 0 &&
                `${r.missing.length} séance${r.missing.length > 1 ? 's' : ''} à compléter, qui ne ser${r.missing.length > 1 ? 'ont' : 'a'} pas imprimée${r.missing.length > 1 ? 's' : ''}`,
        ].filter(Boolean);
        if (why.length === 0 || window.confirm(`Viser quand même le livret de ${r.name} ? Il manque : ${why.join(' ; ')}.`))
            post(route('sessions.booklets.visa', [r.dossier_id, r.person_id, month]));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Livrets', href: `/livrets?session=${session.id}` },
                { title: 'Viser le mois', href: route('sessions.booklets.group', [session.id, month]) },
            ]}
        >
            <Head title={`Viser ${month_label.toLowerCase()}`} />
            <div className="flex max-w-5xl flex-col gap-6 p-4">
                <Heading title={`Viser ${month_label.toLowerCase()}`} description={`${session.label} · pages du centre`} />
                <div className="flex flex-wrap items-center gap-2">
                    <select
                        aria-label="Mois"
                        className="border-input bg-background h-11 rounded-md border px-3 text-sm"
                        value={month}
                        onChange={(e) => router.get(months.find((m) => m.value === e.target.value)?.href ?? '')}
                    >
                        {months.map((m) => (
                            <option key={m.value} value={m.value}>
                                {m.label}
                            </option>
                        ))}
                    </select>
                    {unsigned > 0 && (
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('sessions.booklets.group.signing', [session.id, month])}>
                                <PenLine className="h-4 w-4" />
                                Faire signer à la suite ({unsigned})
                            </Link>
                        </Button>
                    )}
                    <Button
                        className="h-11"
                        disabled={busy || ready === 0}
                        onClick={() => post(route('sessions.booklets.group.visa', [session.id, month]))}
                    >
                        <Stamp className="h-4 w-4" />
                        {ready === 0 ? 'Aucun livret prêt' : ready === 1 ? 'Viser le livret prêt' : `Viser les ${ready} prêts`}
                    </Button>
                </div>
                <p className="text-muted-foreground text-sm">
                    Un livret est prêt quand la dernière séance du mois est passée, que chaque séance est complète et que l'apprenant a signé.
                </p>

                {rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun livret à viser pour ce mois.</p>
                ) : (
                    <ul className="divide-y rounded-md border text-sm">
                        {rows.map((r) => (
                            <li
                                key={`${r.dossier_id}-${r.person_id}`}
                                className="grid gap-2 p-3 md:grid-cols-[1.2fr_0.8fr_1fr_1.6fr] md:items-center"
                            >
                                <Link href={route('sessions.booklets.show', [r.dossier_id, r.person_id])} className="font-semibold hover:underline">
                                    {r.name}
                                </Link>
                                <span>
                                    {r.complete}/{r.total} séance{r.total > 1 ? 's' : ''}
                                </span>
                                <span className={r.signed ? '' : 'text-muted-foreground'}>
                                    {r.signed ? `${SIGNED[r.signed]}${r.signed_at ? ` le ${r.signed_at}` : ''}` : 'À signer'}
                                </span>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="grid gap-1">
                                        {r.state === 'visaed' && (
                                            <span>
                                                Visé le {r.visa?.at}
                                                {r.visa?.by ? ` par ${r.visa.by}` : ''}
                                            </span>
                                        )}
                                        {r.state === 'ready' && (
                                            <span>
                                                <Badge>Prêt</Badge>
                                            </span>
                                        )}
                                        {r.state === 'future' && <span>Visa possible après la séance du {formatDay(r.last)}</span>}
                                        {r.state === 'to_sign' && <span className="text-muted-foreground">Attend la signature</span>}
                                        {r.missing.length > 0 && (
                                            <details>
                                                <summary className="cursor-pointer">
                                                    {r.missing.length} séance{r.missing.length > 1 ? 's' : ''} à compléter
                                                </summary>
                                                <ul className="text-muted-foreground mt-1 grid gap-1">
                                                    {r.missing.map((m, i) => (
                                                        <li key={i}>
                                                            {formatDay(m.date)}, {m.module} :{' '}
                                                            {m.what === 'attendance' ? 'présence à saisir' : 'travail à écrire'}
                                                            {m.trainer ? ` (${m.trainer})` : ''}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </details>
                                        )}
                                    </div>
                                    {(r.state === 'incomplete' || r.state === 'to_sign') && (
                                        <Button type="button" variant="outline" className="h-11" disabled={busy} onClick={() => visaOne(r)}>
                                            Viser quand même
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
