import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { FormEventHandler, useEffect, useState } from 'react';

interface TrashRow {
    key: string;
    type: string;
    id: string;
    title: string;
    detail: string | null;
    deleted_at: string;
    expires_on: string;
    deleted_by: string;
    view_url: string | null;
}

interface Filters {
    type: string;
    depuis: string;
    q: string;
}

interface TrashIndexProps {
    rows: TrashRow[];
    next: string | null;
    unavailable: string[];
    types: { key: string; label: string }[];
    filters: Filters;
    append: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Corbeille', href: '/admin/corbeille' }];

const dateTime = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Europe/Paris' });
const day = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeZone: 'Europe/Paris' });

const selectClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm shadow-xs';

export default function TrashIndex({ rows, next, unavailable, types, filters, append }: TrashIndexProps) {
    const [values, setValues] = useState<Filters>(filters);
    // « Afficher plus » appends the next page to the rows already shown.
    const [shown, setShown] = useState<TrashRow[]>(rows);
    useEffect(() => setShown((current) => (append ? [...current, ...rows] : rows)), [rows, append]);

    const apply: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(route('admin.trash.index'), { ...values }, { preserveState: true, replace: true });
    };

    const more = () => {
        if (next) router.get(route('admin.trash.index'), { ...filters, curseur: next }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const restore = (row: TrashRow) => {
        if (!window.confirm(`Restaurer « ${row.title} » ? Il réapparaîtra là où il était.`)) return;
        router.post(
            route('admin.trash.restore', { key: row.key, id: row.id }),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    // Lists preloaded by the menu would otherwise come back stale.
                    router.flushAll();
                    setShown((current) => current.filter((r) => !(r.key === row.key && r.id === row.id)));
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Corbeille" />

            <div className="flex flex-col gap-6 p-4">
                <Heading title="Corbeille" description="Tout ce qui a été supprimé dans l'organisme. Un élément reste récupérable 12 mois." />

                <form onSubmit={apply} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="grid gap-1">
                        <Label htmlFor="type">Type</Label>
                        <select id="type" className={selectClass} value={values.type} onChange={(e) => setValues({ ...values, type: e.target.value })}>
                            <option value="">Tout</option>
                            {types.map((type) => (
                                <option key={type.key} value={type.key}>
                                    {type.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="depuis">Supprimé</Label>
                        <select id="depuis" className={selectClass} value={values.depuis} onChange={(e) => setValues({ ...values, depuis: e.target.value })}>
                            <option value="7">Les 7 derniers jours</option>
                            <option value="30">Les 30 derniers jours</option>
                            <option value="90">Les 90 derniers jours</option>
                            <option value="all">Depuis 12 mois</option>
                        </select>
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="q">Rechercher</Label>
                        <Input id="q" value={values.q} maxLength={100} onChange={(e) => setValues({ ...values, q: e.target.value })} />
                    </div>
                    <div className="flex items-end gap-2">
                        <Button type="submit">Filtrer</Button>
                    </div>
                </form>

                {unavailable.length > 0 && (
                    <p role="alert" className="text-destructive text-sm">
                        Corbeille indisponible pour : {unavailable.join(', ')}.
                    </p>
                )}

                <section className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">Type</th>
                                <th className="px-4 py-2.5 font-semibold">Élément</th>
                                <th className="px-4 py-2.5 font-semibold">Supprimé par</th>
                                <th className="px-4 py-2.5 font-semibold">Le</th>
                                <th className="px-4 py-2.5 font-semibold">Jusqu'au</th>
                                <th className="px-4 py-2.5">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shown.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground px-4 py-6 text-center">
                                        Rien dans la corbeille.
                                    </td>
                                </tr>
                            )}
                            {shown.map((row) => (
                                <tr key={`${row.key}:${row.id}`} className="border-t align-top">
                                    <td className="px-4 py-2.5 whitespace-nowrap">{row.type}</td>
                                    <td className="px-4 py-2.5">
                                        {row.title}
                                        {row.detail && <div className="text-muted-foreground text-xs">{row.detail}</div>}
                                    </td>
                                    <td className="px-4 py-2.5">{row.deleted_by}</td>
                                    <td className="px-4 py-2.5 whitespace-nowrap">{dateTime.format(new Date(row.deleted_at))}</td>
                                    <td className="px-4 py-2.5 whitespace-nowrap">{day.format(new Date(row.expires_on + 'T12:00:00'))}</td>
                                    <td className="px-4 py-2.5">
                                        <div className="flex justify-end gap-2">
                                            {row.view_url && (
                                                <Button asChild size="sm" variant="outline">
                                                    <Link href={row.view_url}>Voir</Link>
                                                </Button>
                                            )}
                                            <Button size="sm" onClick={() => restore(row)}>
                                                Restaurer
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                {next && (
                    <div>
                        <Button variant="outline" onClick={more}>
                            Afficher plus
                        </Button>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
