import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/crm';
import { sessionDates } from '@/lib/sessions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

interface LearnerRow {
    enrolment_id: string;
    trainee: string;
    session: { label: string; starts_on: string; ends_on: string };
    next_seance: { date: string; starts_at: string; ends_at: string } | null;
    hours: { realised_minutes: number; planned_minutes: number };
    /** A half-day open today that he has not signed. */
    signature_missing: boolean;
    booklet_href: string | null;
    suivi_href: string;
}

type Filter = 'en-cours' | 'a-venir' | 'terminees';

interface Props {
    rows: LearnerRow[];
    total: number;
    per_page: number;
    page: number;
    filter: Filter;
    search: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Mes apprenants', href: '/mes-apprenants' }];

const FILTERS: { key: Filter; label: string }[] = [
    { key: 'en-cours', label: 'En cours' },
    { key: 'a-venir', label: 'À venir' },
    { key: 'terminees', label: 'Terminées' },
];

/** « 12 h 30 », « 35 h ». */
function hoursLabel(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;

    return m === 0 ? `${h} h` : `${h} h ${String(m).padStart(2, '0')}`;
}

/** « 09:00 » → « 9 h », « 09:30 » → « 9 h 30 ». */
function timeLabel(time: string): string {
    const [h, m] = time.split(':');

    return m === undefined || m === '00' ? `${Number(h)} h` : `${Number(h)} h ${m}`;
}

function nextLabel(next: LearnerRow['next_seance']): string {
    return next === null ? 'Aucune' : `${formatDate(next.date)}, ${timeLabel(next.starts_at)} à ${timeLabel(next.ends_at)}`;
}

function Actions({ row }: { row: LearnerRow }) {
    return (
        <div className="flex flex-wrap gap-2">
            <Button asChild size="sm" variant="outline">
                <Link href={row.suivi_href}>Suivi</Link>
            </Button>
            {row.booklet_href && (
                <Button asChild size="sm" variant="outline">
                    <Link href={row.booklet_href}>Livret</Link>
                </Button>
            )}
        </div>
    );
}

/** « Mes apprenants »: the trainees of the sessions where the trainer teaches. */
export default function MyLearners({ rows, total, per_page: perPage, page, filter, search }: Props) {
    const [q, setQ] = useState(search);
    const go = (params: Record<string, string | number | undefined>) =>
        router.get('/mes-apprenants', { filtre: filter, q: q || undefined, ...params }, { preserveState: true, preserveScroll: true, replace: true });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        go({ page: undefined });
    };
    const pages = Math.max(1, Math.ceil(total / perPage));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Mes apprenants" />
            <div className="grid gap-4 p-4">
                <Heading title="Mes apprenants" description="Les stagiaires des sessions où vous intervenez." />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div role="tablist" aria-label="Période" className="flex gap-5 border-b text-sm">
                        {FILTERS.map((f) => (
                            <button
                                key={f.key}
                                type="button"
                                role="tab"
                                aria-selected={filter === f.key}
                                onClick={() => go({ filtre: f.key, page: undefined })}
                                className={`-mb-px border-b-2 py-2 ${filter === f.key ? 'border-foreground font-semibold' : 'text-muted-foreground border-transparent'}`}
                            >
                                {f.label}
                            </button>
                        ))}
                    </div>
                    <form onSubmit={submit} role="search" className="flex w-full gap-2 sm:w-auto">
                        <Input
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Rechercher un apprenant"
                            aria-label="Rechercher un apprenant"
                            className="w-full sm:w-64"
                        />
                        <Button type="submit" variant="outline">
                            Rechercher
                        </Button>
                    </form>
                </div>

                {rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun apprenant pour le moment.</p>
                ) : (
                    <>
                        <div className="hidden overflow-x-auto sm:block">
                            <table className="w-full text-left text-sm">
                                <thead className="text-muted-foreground border-b text-xs">
                                    <tr>
                                        <th className="py-2 pr-3 font-semibold">Apprenant</th>
                                        <th className="py-2 pr-3 font-semibold">Session</th>
                                        <th className="py-2 pr-3 font-semibold">Prochaine séance</th>
                                        <th className="py-2 pr-3 font-semibold">Heures</th>
                                        <th className="py-2 font-semibold">
                                            <span className="sr-only">Actions</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr key={row.enrolment_id} className="border-b align-top">
                                            <td className="py-2 pr-3">
                                                <span className="font-semibold">{row.trainee}</span>{' '}
                                                {row.signature_missing && <Badge variant="outline">À signer</Badge>}
                                            </td>
                                            <td className="py-2 pr-3">
                                                {row.session.label}
                                                <span className="text-muted-foreground block text-xs">{sessionDates(row.session)}</span>
                                            </td>
                                            <td className="py-2 pr-3">{nextLabel(row.next_seance)}</td>
                                            <td className="py-2 pr-3 whitespace-nowrap">
                                                {hoursLabel(row.hours.realised_minutes)} / {hoursLabel(row.hours.planned_minutes)}
                                            </td>
                                            <td className="py-2">
                                                <Actions row={row} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="grid gap-3 sm:hidden">
                            {rows.map((row) => (
                                <li key={row.enrolment_id} className="grid gap-1 rounded-lg border p-3 text-sm">
                                    <p>
                                        <span className="font-semibold">{row.trainee}</span>{' '}
                                        {row.signature_missing && <Badge variant="outline">À signer</Badge>}
                                    </p>
                                    <p>{row.session.label}</p>
                                    <p className="text-muted-foreground text-xs">{sessionDates(row.session)}</p>
                                    <p>Prochaine séance : {nextLabel(row.next_seance)}</p>
                                    <p>
                                        Heures : {hoursLabel(row.hours.realised_minutes)} / {hoursLabel(row.hours.planned_minutes)}
                                    </p>
                                    <Actions row={row} />
                                </li>
                            ))}
                        </ul>

                        {pages > 1 && (
                            <nav aria-label="Pagination" className="flex items-center justify-between text-sm">
                                <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => go({ page: page - 1 })}>
                                    Précédent
                                </Button>
                                <span>
                                    Page {page} sur {pages}
                                </span>
                                <Button variant="outline" size="sm" disabled={page >= pages} onClick={() => go({ page: page + 1 })}>
                                    Suivant
                                </Button>
                            </nav>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
