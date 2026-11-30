import { FilterSelect } from '@/components/crm/filter-select';
import { FichePicker, type PickedFiche } from '@/components/finance/fiche-picker';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/revenue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus, Search } from 'lucide-react';
import { useEffect, useState, type FormEventHandler } from 'react';

interface FunderRow {
    id: string;
    name: string;
    types: string[];
    agreed_cents: number;
    billed_cents: number;
    paid_cents: number;
    remaining_cents: number;
    overdue_cents: number;
    invoices: number;
}

interface Filters {
    q: string | null;
    type: string | null;
    open: boolean;
    page: number;
}

interface CatalogueEntry {
    key: string;
    name: string;
    group: string;
    present: boolean;
}

interface Props {
    rows: FunderRow[];
    totals: { billed_cents: number; remaining_cents: number; overdue_cents: number };
    pagination: { page: number; last_page: number; total: number };
    filters: Filters;
    types: { value: string; label: string; kind: 'opco' | 'public' }[];
    catalogue: { groups: { key: string; label: string }[]; entries: CatalogueEntry[] } | null;
    can: { manage: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Financeurs', href: '/finance/funders' }];

/** « 1 234,56 € », or a dash for nothing. */
const amount = (cents: number) => (cents === 0 ? '-' : formatCents(cents));

/** Finance › Financeurs: the OPCO and public funders, and what each owes (2026-11-30). */
export default function FundersIndex({ rows, totals, pagination, filters, types, catalogue, can }: Props) {
    const [search, setSearch] = useState(filters.q ?? '');
    const [adding, setAdding] = useState(false);

    const visit = (changes: Partial<Filters>) => {
        const next = { ...filters, page: 1, ...changes };
        const query: Record<string, string> = {};
        if (next.q) query.q = next.q;
        if (next.type) query.type = next.type;
        if (next.open) query.open = '1';
        if (next.page > 1) query.page = String(next.page);
        router.get('/finance/funders', query, { preserveState: true, replace: true });
    };

    // The search runs once typing pauses.
    useEffect(() => {
        if ((filters.q ?? '') === search) return;
        const timer = setTimeout(() => visit({ q: search.trim() || null }), 300);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Financeurs" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading title="Financeurs" description="Les OPCO et financeurs publics, leurs règles de facturation et ce que chacun doit." />
                    {can.manage && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="h-4 w-4" />
                            Ajouter
                        </Button>
                    )}
                </div>

                <section aria-label="Filtres" className="grid gap-3 rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="grid gap-1">
                        <Label htmlFor="funder-search" className="text-xs">
                            Rechercher
                        </Label>
                        <div className="relative">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2 h-4 w-4 -translate-y-1/2" />
                            <Input
                                id="funder-search"
                                className="pl-8"
                                placeholder="Nom ou SIRET"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>
                    </div>
                    <FilterSelect label="Type" value={filters.type} options={types} onChange={(v) => visit({ type: v })} />
                    <Label className="flex items-end gap-2 pb-2 font-normal">
                        <Checkbox checked={filters.open} onCheckedChange={(v) => visit({ open: v === true })} />
                        Avec encours
                    </Label>
                </section>

                {rows.length === 0 ? (
                    <div className="text-muted-foreground rounded-xl border p-8 text-center text-sm">
                        {pagination.total === 0 && !filters.q && !filters.type && !filters.open
                            ? 'Aucun financeur dans l’annuaire. Ajoutez les OPCO et financeurs publics avec lesquels vous travaillez.'
                            : 'Aucun financeur ne correspond à ces filtres.'}
                    </div>
                ) : (
                    <>
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Nom</th>
                                        <th className="px-3 py-2 font-medium">Type</th>
                                        <th className="px-3 py-2 text-right font-medium">Facturé</th>
                                        <th className="px-3 py-2 text-right font-medium">Reste dû</th>
                                        <th className="px-3 py-2 text-right font-medium">Retard</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((r) => (
                                        <tr
                                            key={r.id}
                                            className="hover:bg-muted/30 cursor-pointer border-t"
                                            onClick={() => router.get(route('finance.funders.show', r.id))}
                                        >
                                            <td className="px-3 py-2">
                                                <Link href={route('finance.funders.show', r.id)} className="font-medium hover:underline">
                                                    {r.name}
                                                </Link>
                                            </td>
                                            <td className="text-muted-foreground px-3 py-2">{r.types.join(', ')}</td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{amount(r.billed_cents)}</td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{amount(r.remaining_cents)}</td>
                                            <td
                                                className={`px-3 py-2 text-right whitespace-nowrap tabular-nums ${r.overdue_cents > 0 ? 'text-destructive font-medium' : ''}`}
                                            >
                                                {amount(r.overdue_cents)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="bg-muted/30 border-t">
                                    <tr>
                                        <td className="px-3 py-2 font-medium" colSpan={2}>
                                            Total ({pagination.total} financeur{pagination.total > 1 ? 's' : ''})
                                        </td>
                                        <td className="px-3 py-2 text-right font-medium whitespace-nowrap tabular-nums">
                                            {amount(totals.billed_cents)}
                                        </td>
                                        <td className="px-3 py-2 text-right font-medium whitespace-nowrap tabular-nums">
                                            {amount(totals.remaining_cents)}
                                        </td>
                                        <td
                                            className={`px-3 py-2 text-right font-medium whitespace-nowrap tabular-nums ${totals.overdue_cents > 0 ? 'text-destructive' : ''}`}
                                        >
                                            {amount(totals.overdue_cents)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        {pagination.last_page > 1 && (
                            <nav aria-label="Pagination" className="flex items-center justify-between gap-2 text-sm">
                                <span className="text-muted-foreground">
                                    Page {pagination.page} sur {pagination.last_page}
                                </span>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={pagination.page <= 1}
                                        onClick={() => visit({ page: pagination.page - 1 })}
                                    >
                                        <ChevronLeft className="h-4 w-4" />
                                        Précédent
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={pagination.page >= pagination.last_page}
                                        onClick={() => visit({ page: pagination.page + 1 })}
                                    >
                                        Suivant
                                        <ChevronRight className="h-4 w-4" />
                                    </Button>
                                </div>
                            </nav>
                        )}
                    </>
                )}
            </div>
            {adding && catalogue && <AddFunderDialog catalogue={catalogue} types={types} onClose={() => setAdding(false)} />}
        </AppLayout>
    );
}

function AddFunderDialog({ catalogue, types, onClose }: { catalogue: NonNullable<Props['catalogue']>; types: Props['types']; onClose: () => void }) {
    const [tab, setTab] = useState<'catalogue' | 'fiche'>('catalogue');
    const prefill = useForm<{ keys: string[] }>({ keys: [] });
    const existing = useForm({ organisation_id: '', type_id: types[0]?.value ?? '' });
    const [fiche, setFiche] = useState<PickedFiche | null>(null);

    const toggle = (key: string, on: boolean) =>
        prefill.setData('keys', on ? [...prefill.data.keys, key] : prefill.data.keys.filter((k) => k !== key));

    const submitCatalogue: FormEventHandler = (e) => {
        e.preventDefault();
        prefill.post(route('finance.funders.prefill'), { preserveScroll: true, onSuccess: onClose });
    };
    const submitFiche: FormEventHandler = (e) => {
        e.preventDefault();
        existing.post(route('finance.funders.store'));
    };

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Ajouter des financeurs</DialogTitle>
                    <DialogDescription>
                        Chaque financeur reste une fiche entreprise du CRM : une fiche existante (même nom ou même SIRET) est reprise, jamais
                        dupliquée.
                    </DialogDescription>
                </DialogHeader>

                <ToggleGroup
                    type="single"
                    variant="outline"
                    value={tab}
                    onValueChange={(v) => v && setTab(v as 'catalogue' | 'fiche')}
                    className="justify-start"
                >
                    <ToggleGroupItem value="catalogue">Depuis l’annuaire</ToggleGroupItem>
                    <ToggleGroupItem value="fiche">Fiche existante</ToggleGroupItem>
                </ToggleGroup>

                {tab === 'catalogue' ? (
                    <form onSubmit={submitCatalogue} className="grid gap-4">
                        {catalogue.groups.map((g) => (
                            <fieldset key={g.key} className="grid gap-2">
                                <legend className="mb-1 text-sm font-semibold">{g.label}</legend>
                                <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                                    {catalogue.entries
                                        .filter((e) => e.group === g.key)
                                        .map((e) => (
                                            <Label key={e.key} className="flex items-center gap-2 font-normal">
                                                <Checkbox
                                                    checked={e.present || prefill.data.keys.includes(e.key)}
                                                    disabled={e.present}
                                                    onCheckedChange={(v) => toggle(e.key, v === true)}
                                                />
                                                <span className={e.present ? 'text-muted-foreground' : ''}>
                                                    {e.name}
                                                    {e.present && <span className="ml-1 text-xs">(déjà dans l’annuaire)</span>}
                                                </span>
                                            </Label>
                                        ))}
                                </div>
                            </fieldset>
                        ))}
                        <InputError message={prefill.errors.keys} />
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={onClose}>
                                Annuler
                            </Button>
                            <Button type="submit" disabled={prefill.processing || prefill.data.keys.length === 0}>
                                Ajouter la sélection{prefill.data.keys.length > 0 ? ` (${prefill.data.keys.length})` : ''}
                            </Button>
                        </DialogFooter>
                    </form>
                ) : (
                    <form onSubmit={submitFiche} className="grid gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="funder-fiche">Entreprise du CRM</Label>
                            <FichePicker
                                id="funder-fiche"
                                value={fiche}
                                onlyOrganisations
                                endpoint="/finance/funders-lookup"
                                placeholder="Rechercher une entreprise (nom, ville ou SIRET)…"
                                onChange={(f) => {
                                    setFiche(f);
                                    existing.setData('organisation_id', f?.id ?? '');
                                }}
                            />
                            <InputError message={existing.errors.organisation_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="funder-type">Type</Label>
                            <Select value={existing.data.type_id} onValueChange={(v) => existing.setData('type_id', v)}>
                                <SelectTrigger id="funder-type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {types.map((t) => (
                                        <SelectItem key={t.value} value={t.value}>
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={onClose}>
                                Annuler
                            </Button>
                            <Button type="submit" disabled={existing.processing || !existing.data.organisation_id}>
                                Ajouter
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
