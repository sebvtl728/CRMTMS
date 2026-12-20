import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { PenLine, Stamp } from 'lucide-react';
import { useState } from 'react';

interface Row {
    dossier_id: string;
    person_id: string;
    trainee: string;
    training: string | null;
    /** False: the alternance contract opens the booklet before any session. */
    enrolled: boolean;
    parts: { centre: boolean; company: boolean; placement: boolean };
    pending: number;
    /** Placements: how many, signed by both, ended and still to sign; null without placement. */
    placement: { total: number; signed: number; waiting: number } | null;
    /** The signed opening of the apprenticeship booklet, once begun. */
    opening: { status: 'pending' | 'visaed'; late: boolean; note: boolean } | null;
}

interface Props {
    rows: Row[];
    total: number;
    page: number;
    last_page: number;
    q: string;
    part: string;
    opening: '' | 'retard' | 'erreur';
    session: string;
    parts_options: { value: string; label: string }[];
    session_options: { value: string; label: string }[];
    formation: string;
    das: string;
    formation_options: { value: string; label: string }[];
    das_options: { value: string; label: string }[];
    /** Trainees of the session or training filtered on who have no booklet, and why. */
    missing: { trainee: string; training: string | null; reason: string; settings_href: string | null }[];
    /** « Viser le mois » of the session filtered on. */
    visa_href: string | null;
    opening_href: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Livrets', href: '/livrets' }];

const PARTS: { key: keyof Row['parts']; label: string }[] = [
    { key: 'centre', label: 'Centre' },
    { key: 'company', label: 'Entreprise' },
    { key: 'placement', label: 'Stage' },
];

export default function BookletsIndex({
    rows,
    total,
    page,
    last_page,
    q,
    part,
    opening,
    session,
    parts_options,
    session_options,
    formation,
    das,
    formation_options,
    das_options,
    missing,
    visa_href,
    opening_href,
}: Props) {
    const [search, setSearch] = useState(q);
    const go = (filters: { q?: string; partie?: string; ouverture?: string; session?: string; formation?: string; das?: string; page?: number }) => {
        // A new filter starts back on the first page.
        const query = Object.fromEntries(
            Object.entries({ q, partie: part, ouverture: opening, session, formation, das, page: undefined, ...filters }).filter(([, v]) => v),
        );
        router.get(route('sessions.booklets.index'), query, { preserveState: true, replace: true });
    };
    const selectClass = 'border-input bg-background min-h-11 rounded-md border px-3 text-sm';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Livrets" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Livrets"
                    description="Les stagiaires dont vous suivez le livret : pages du centre, livrets de stage, visas et grille de compétences."
                />
                <div className="flex flex-wrap items-center gap-2">
                    <form
                        className="w-full max-w-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            go({ q: search });
                        }}
                    >
                        <Input
                            aria-label="Rechercher un stagiaire"
                            placeholder="Rechercher un stagiaire…"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </form>
                    <select
                        aria-label="Filtrer par session"
                        className={selectClass}
                        value={session}
                        onChange={(e) => go({ session: e.target.value })}
                    >
                        <option value="">Toutes les sessions</option>
                        {session_options.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Filtrer par DAS" className={selectClass} value={das} onChange={(e) => go({ das: e.target.value })}>
                        <option value="">Tous les DAS</option>
                        {das_options.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Filtrer par formation"
                        className={selectClass}
                        value={formation}
                        onChange={(e) => go({ formation: e.target.value })}
                    >
                        <option value="">Toutes les formations</option>
                        {formation_options.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Filtrer par partie" className={selectClass} value={part} onChange={(e) => go({ partie: e.target.value })}>
                        <option value="">Toutes les parties</option>
                        {parts_options.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Filtrer par ouverture"
                        className={selectClass}
                        value={opening}
                        onChange={(e) => go({ ouverture: e.target.value })}
                    >
                        <option value="">Toutes les ouvertures</option>
                        <option value="retard">Ouverture en retard</option>
                        <option value="erreur">Erreur signalée</option>
                    </select>
                    {opening_href && (
                        <Button asChild variant="outline">
                            <Link href={opening_href}>
                                <PenLine className="h-4 w-4" />
                                Ouverture du groupe
                            </Link>
                        </Button>
                    )}
                    {visa_href && (
                        <Button asChild>
                            <Link href={visa_href}>
                                <Stamp className="h-4 w-4" />
                                Viser le mois
                            </Link>
                        </Button>
                    )}
                </div>

                {missing.length > 0 && (
                    <section aria-label="Sans livret" className="grid gap-2 rounded-lg border p-4">
                        <h2 className="font-semibold">Sans livret ({missing.length})</h2>
                        <ul className="grid gap-1 text-sm">
                            {missing.map((m, i) => (
                                <li key={i} className="flex flex-wrap items-center gap-2">
                                    <span>{m.trainee}</span>
                                    {m.training && <span className="text-muted-foreground">· {m.training}</span>}
                                    <span className="text-muted-foreground">· {m.reason}</span>
                                    {m.settings_href && (
                                        <Link href={m.settings_href} className="text-primary hover:underline">
                                            Activer depuis la formation
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun livret à suivre.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Stagiaire</th>
                                    <th className="px-3 py-2 font-medium">Formation</th>
                                    <th className="px-3 py-2 font-medium">Parties</th>
                                    <th className="px-3 py-2 font-medium">Ouverture</th>
                                    <th className="px-3 py-2 font-medium">Pages du centre à viser</th>
                                    <th className="px-3 py-2 font-medium">Livrets de stage</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={`${r.dossier_id}-${r.person_id}`} className="border-t">
                                        <td className="px-3 py-2 font-medium">
                                            <Link href={route('sessions.booklets.show', [r.dossier_id, r.person_id])} className="hover:underline">
                                                {r.trainee}
                                            </Link>
                                            {!r.enrolled && (
                                                <Badge variant="outline" className="ml-2">
                                                    Pas encore inscrit
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">{r.training ?? '-'}</td>
                                        <td className="px-3 py-2">
                                            <div className="flex flex-wrap gap-1">
                                                {PARTS.filter((p) => r.parts[p.key]).map((p) => (
                                                    <Badge key={p.key} variant="secondary">
                                                        {p.label}
                                                    </Badge>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2">
                                            {r.opening ? (
                                                <Link
                                                    href={`${route('sessions.booklets.show', [r.dossier_id, r.person_id])}?partie=ouverture`}
                                                    className="flex flex-wrap items-center gap-2 hover:underline"
                                                >
                                                    {r.opening.status === 'visaed' ? 'Visée' : 'En cours'}
                                                    {r.opening.late && <Badge variant="destructive">En retard</Badge>}
                                                    {r.opening.note && <Badge variant="destructive">Erreur signalée</Badge>}
                                                </Link>
                                            ) : (
                                                <span className="text-muted-foreground">-</span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            {r.pending > 0 ? (
                                                <Badge variant="destructive">{r.pending}</Badge>
                                            ) : (
                                                <span className="text-muted-foreground">Aucune</span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            {r.placement ? (
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span>
                                                        {r.placement.signed}/{r.placement.total} signé{r.placement.signed > 1 ? 's' : ''}
                                                    </span>
                                                    {r.placement.waiting > 0 && <Badge variant="destructive">{r.placement.waiting} à signer</Badge>}
                                                </div>
                                            ) : (
                                                <span className="text-muted-foreground">-</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {last_page > 1 && (
                    <nav className="flex items-center gap-3 text-sm" aria-label="Pagination">
                        <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => go({ page: page - 1 })}>
                            Précédent
                        </Button>
                        <span className="text-muted-foreground">
                            Page {page} sur {last_page} - {total} livrets
                        </span>
                        <Button variant="outline" size="sm" disabled={page >= last_page} onClick={() => go({ page: page + 1 })}>
                            Suivant
                        </Button>
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}
