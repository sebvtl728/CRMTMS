import { FilterSelect } from '@/components/crm/filter-select';
import Heading from '@/components/heading';
import { commitmentStateVariant } from '@/components/marches/commitment-state';
import { PlacesBadge, type PlaceCounts } from '@/components/marches/places-badge';
import { type Option } from '@/components/qualite/register-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, Plus } from 'lucide-react';

interface Row {
    id: string;
    type: string | null;
    reference: string | null;
    title: string;
    buyer: string | null;
    das: string | null;
    starts_on: string;
    ends_on: string;
    state: 'upcoming' | 'current' | 'ended';
    state_label: string;
    places: PlaceCounts;
    alerts: number;
}

type Filters = Partial<Record<'buyer' | 'type' | 'state' | 'das' | 'alerte' | 'miens', string | null>>;

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Marchés publics', href: '/marches' }];

const period = (c: Row) => `${formatDate(c.starts_on)} au ${formatDate(c.ends_on)}`;

function AlertsLine({ count }: { count: number }) {
    if (count === 0) return null;

    return (
        <div className="text-destructive flex items-center gap-1 text-xs">
            <AlertTriangle className="h-3 w-3" />
            {count} alerte{count > 1 ? 's' : ''}
        </div>
    );
}

/** Marchés publics: the commitments of the organisme (markets, agreements, individual aid) with their places. */
export default function CommitmentsIndex({
    commitments,
    filters,
    options,
    can,
}: {
    commitments: Row[];
    filters: Filters;
    options: { buyers: Option[]; types: Option[]; das: Option[]; states: Option[] };
    can: { manage: boolean };
}) {
    const filter = (key: keyof Filters, value: string | null) =>
        router.get('/marches', { ...filters, [key]: value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
    const filtered = Object.values(filters).some(Boolean);
    const stateBadge = (c: Row) => (
        <Badge variant={commitmentStateVariant(c.state)} className="whitespace-nowrap">
            {c.state_label}
        </Badge>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Marchés publics" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Marchés publics"
                        description="Marchés, accords-cadres, conventions et aides individuelles, avec leurs lots et leurs places."
                    />
                    <div className="flex flex-wrap items-start gap-2">
                        <Button asChild variant="outline">
                            <Link href="/marches/suivis">
                                <CalendarClock className="h-4 w-4" />
                                Suivis à 6 mois
                            </Link>
                        </Button>
                        {can.manage && (
                            <Button asChild>
                                <Link href="/marches/create">
                                    <Plus className="h-4 w-4" />
                                    Nouvel engagement
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <section aria-label="Filtres" className="bg-muted grid gap-3 rounded-lg p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <FilterSelect label="Acheteur" value={filters.buyer ?? null} options={options.buyers} onChange={(v) => filter('buyer', v)} />
                    <FilterSelect label="Type" value={filters.type ?? null} options={options.types} onChange={(v) => filter('type', v)} />
                    <FilterSelect label="État" value={filters.state ?? null} options={options.states} onChange={(v) => filter('state', v)} />
                    <FilterSelect label="DAS" value={filters.das ?? null} options={options.das} onChange={(v) => filter('das', v)} />
                    <div className="flex flex-wrap items-center gap-4 sm:col-span-2 lg:col-span-4">
                        <Label className="flex items-center gap-2 text-sm font-normal">
                            <Checkbox checked={filters.alerte === '1'} onCheckedChange={(v) => filter('alerte', v === true ? '1' : null)} />
                            Avec alerte
                        </Label>
                        <Label className="flex items-center gap-2 text-sm font-normal">
                            <Checkbox checked={filters.miens === '1'} onCheckedChange={(v) => filter('miens', v === true ? '1' : null)} />
                            Mes engagements
                        </Label>
                        {filtered && (
                            <Button type="button" variant="ghost" size="sm" onClick={() => router.get('/marches')}>
                                Réinitialiser
                            </Button>
                        )}
                    </div>
                </section>

                <p className="text-sm">
                    {commitments.length} engagement{commitments.length > 1 ? 's' : ''}
                </p>

                {commitments.length === 0 ? (
                    <div className="text-muted-foreground bg-muted grid justify-items-center gap-3 rounded-lg p-8 text-center text-sm">
                        {filtered ? 'Aucun engagement ne correspond à ces filtres.' : 'Aucun engagement pour le moment.'}
                        {!filtered && can.manage && (
                            <Button asChild>
                                <Link href="/marches/create">
                                    <Plus className="h-4 w-4" />
                                    Nouvel engagement
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <div className="hidden overflow-x-auto rounded-lg border md:block">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left">
                                    <tr>
                                        <th className="px-3 py-2.5 font-semibold">Engagement</th>
                                        <th className="px-3 py-2.5 font-semibold">Acheteur</th>
                                        <th className="px-3 py-2.5 font-semibold">Type</th>
                                        <th className="px-3 py-2.5 font-semibold">Période</th>
                                        <th className="px-3 py-2.5 font-semibold">État</th>
                                        <th className="px-3 py-2.5 font-semibold">Places</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {commitments.map((c) => (
                                        <tr key={c.id} className="hover:bg-muted/60 border-t align-top">
                                            <td className="px-3 py-2.5">
                                                <Link href={`/marches/${c.id}`} className="text-primary font-semibold hover:underline">
                                                    {c.title}
                                                </Link>
                                                {c.reference && <div className="text-muted-foreground text-xs">N° {c.reference}</div>}
                                                <AlertsLine count={c.alerts} />
                                            </td>
                                            <td className="px-3 py-2.5">
                                                {c.buyer ?? '-'}
                                                {c.das && <div className="text-muted-foreground text-xs">{c.das}</div>}
                                            </td>
                                            <td className="px-3 py-2.5">{c.type ?? '-'}</td>
                                            <td className="px-3 py-2.5 whitespace-nowrap tabular-nums">{period(c)}</td>
                                            <td className="px-3 py-2.5">{stateBadge(c)}</td>
                                            <td className="px-3 py-2.5 whitespace-nowrap">
                                                <PlacesBadge counts={c.places} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="grid gap-2 md:hidden">
                            {commitments.map((c) => (
                                <li key={c.id} className="grid gap-1 rounded-lg border p-3 text-sm">
                                    <div className="flex items-start justify-between gap-2">
                                        <Link href={`/marches/${c.id}`} className="text-primary font-semibold hover:underline">
                                            {c.title}
                                        </Link>
                                        {stateBadge(c)}
                                    </div>
                                    <div className="text-muted-foreground text-xs">
                                        {[c.reference && `N° ${c.reference}`, c.buyer, c.type, period(c)].filter(Boolean).join(' · ')}
                                    </div>
                                    <PlacesBadge counts={c.places} />
                                    <AlertsLine count={c.alerts} />
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
