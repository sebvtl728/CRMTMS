import Heading from '@/components/heading';
import { PlacesBadge, type PlaceCounts } from '@/components/marches/places-badge';
import { Choice, type Option } from '@/components/qualite/register-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Plus } from 'lucide-react';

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
    const filter = (key: keyof Filters, value: string) =>
        router.get('/marches', { ...filters, [key]: value || undefined }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Marchés publics" />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        title="Marchés publics"
                        description="Marchés, accords-cadres, conventions et aides individuelles, avec leurs lots et leurs places."
                    />
                    {can.manage && (
                        <Button asChild>
                            <Link href="/marches/create">
                                <Plus className="h-4 w-4" />
                                Nouvel engagement
                            </Link>
                        </Button>
                    )}
                </div>
                <div className="grid gap-3 sm:grid-cols-4">
                    <Choice
                        id="buyer"
                        label="Acheteur"
                        value={filters.buyer ?? ''}
                        options={options.buyers}
                        none="Tous"
                        onChange={(v) => filter('buyer', v)}
                    />
                    <Choice
                        id="type"
                        label="Type"
                        value={filters.type ?? ''}
                        options={options.types}
                        none="Tous"
                        onChange={(v) => filter('type', v)}
                    />
                    <Choice
                        id="state"
                        label="État"
                        value={filters.state ?? ''}
                        options={options.states}
                        none="Tous"
                        onChange={(v) => filter('state', v)}
                    />
                    <Choice id="das" label="DAS" value={filters.das ?? ''} options={options.das} none="Tous" onChange={(v) => filter('das', v)} />
                </div>
                <div className="flex flex-wrap gap-4 text-sm">
                    <label className="flex items-center gap-2">
                        <input type="checkbox" checked={filters.alerte === '1'} onChange={(e) => filter('alerte', e.target.checked ? '1' : '')} />
                        Avec alerte
                    </label>
                    <label className="flex items-center gap-2">
                        <input type="checkbox" checked={filters.miens === '1'} onChange={(e) => filter('miens', e.target.checked ? '1' : '')} />
                        Mes engagements
                    </label>
                </div>
                {commitments.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun engagement.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="p-2">Engagement</th>
                                    <th className="p-2">Acheteur</th>
                                    <th className="p-2">Type</th>
                                    <th className="p-2">Période</th>
                                    <th className="p-2">État</th>
                                    <th className="p-2">Places</th>
                                </tr>
                            </thead>
                            <tbody>
                                {commitments.map((c) => (
                                    <tr key={c.id} className="border-t">
                                        <td className="p-2">
                                            <Link href={`/marches/${c.id}`} className="text-primary underline">
                                                {c.title}
                                            </Link>
                                            {c.reference && <div className="text-muted-foreground text-xs">N° {c.reference}</div>}
                                            {c.alerts > 0 && (
                                                <div className="text-destructive flex items-center gap-1 text-xs">
                                                    <AlertTriangle className="h-3 w-3" />
                                                    {c.alerts} alerte{c.alerts > 1 ? 's' : ''}
                                                </div>
                                            )}
                                        </td>
                                        <td className="p-2">{c.buyer ?? '-'}</td>
                                        <td className="p-2">{c.type ?? '-'}</td>
                                        <td className="p-2 whitespace-nowrap">
                                            {formatDate(c.starts_on)} au {formatDate(c.ends_on)}
                                        </td>
                                        <td className="p-2">
                                            <Badge variant={c.state === 'current' ? 'default' : c.state === 'upcoming' ? 'outline' : 'secondary'}>
                                                {c.state_label}
                                            </Badge>
                                        </td>
                                        <td className="p-2">
                                            <PlacesBadge counts={c.places} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
