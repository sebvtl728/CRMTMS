import { PartnerActualDialog, PartnerOfferDeleteDialog, PartnerOfferDialog, PartnerSaleDialog } from '@/components/crm/partner-dialogs';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDay } from '@/lib/crm';
import { DIRECTIONS, type OfferRow, type Option, type PartnerOption, type SaleRow, shareLabel, type Totals } from '@/lib/partners';
import { formatCents, formatCentsWhole } from '@/lib/revenue';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Download, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Filters {
    from: string;
    to: string;
    direction: string | null;
    invoiced_by: string | null;
    partner: string | null;
    offer: string | null;
    das: string | null;
    organisation: string | null;
    person: string | null;
}

interface Props {
    filters: Filters;
    sale_rows: SaleRow[];
    totals: Totals;
    offer_rows: OfferRow[];
    partner_options: PartnerOption[];
    unit_options: Option[];
    das_options: Option[];
    client_options: { id: string; kind: 'organisation' | 'person'; label: string }[];
    user_options: { value: string; label: string }[];
    can: { manage: boolean; manage_offers: boolean; delete_offers: boolean; export: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Partenaires', href: '/crm/partners' }];
const quantity = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
const SELECT = 'border-input bg-background focus:ring-ring h-9 rounded-md border px-3 text-sm focus:ring-2 focus:outline-hidden';

function Stat({ label, value, hint }: { label: string; value: string; hint?: string }) {
    return (
        <div className="rounded-xl border p-4">
            <p className="text-muted-foreground text-sm">{label}</p>
            <p className="text-xl font-semibold tabular-nums">{value}</p>
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
        </div>
    );
}

export default function PartnersIndex({
    filters,
    sale_rows,
    totals,
    offer_rows,
    partner_options,
    unit_options,
    das_options,
    client_options,
    user_options,
    can,
}: Props) {
    const [tab, setTab] = useState<'sales' | 'offers'>('sales');
    const [offerDialog, setOfferDialog] = useState<{ open: boolean; offer: OfferRow | null }>({ open: false, offer: null });
    const [saleDialog, setSaleDialog] = useState<{ open: boolean; sale: SaleRow | null }>({ open: false, sale: null });
    const [actual, setActual] = useState<SaleRow | null>(null);

    const filter = (key: keyof Filters, value: string) => {
        const next = { ...filters, [key]: value || null };
        router.get(route('crm.partners.index'), Object.fromEntries(Object.entries(next).filter(([, v]) => v)), {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };
    const exportUrl = `${route('crm.partners.export')}?${new URLSearchParams(Object.entries(filters).filter(([, v]) => v) as [string, string][])}`;

    const removeSale = (sale: SaleRow) => {
        if (window.confirm(`Supprimer le mouvement « ${sale.label ?? ''} » du ${formatDay(sale.performed_on)} ?`)) {
            router.delete(route('crm.partners.sales.destroy', sale.id), { preserveScroll: true });
        }
    };
    const [retiring, setRetiring] = useState<OfferRow | null>(null);
    const removeOffer = (offer: OfferRow) => {
        if (offer.sales_count > 0) {
            setRetiring(offer);
        } else if (window.confirm(`Supprimer « ${offer.label} » ?`)) {
            router.delete(route('crm.partners.offers.destroy', offer.id), { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Partenaires" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading title="Partenaires" description="Sous-traitants et revendeurs : formations, mouvements et marge de l'organisme (HT)" />
                    <div className="flex flex-wrap gap-2">
                        {can.export && tab === 'sales' && (
                            <Button asChild variant="outline">
                                <a href={exportUrl}>
                                    <Download className="h-4 w-4" />
                                    Exporter
                                </a>
                            </Button>
                        )}
                        {can.manage_offers && tab === 'offers' && (
                            <Button type="button" onClick={() => setOfferDialog({ open: true, offer: null })}>
                                <Plus className="h-4 w-4" />
                                Formation partenaire
                            </Button>
                        )}
                        {can.manage && tab === 'sales' && (
                            <Button
                                type="button"
                                onClick={() => setSaleDialog({ open: true, sale: null })}
                                disabled={offer_rows.every((o) => o.archived)}
                            >
                                <Plus className="h-4 w-4" />
                                Mouvement
                            </Button>
                        )}
                    </div>
                </div>

                <div role="tablist" aria-label="Partenaires" className="flex gap-1">
                    {(
                        [
                            ['sales', 'Mouvements'],
                            ['offers', 'Formations partenaires'],
                        ] as const
                    ).map(([key, label]) => (
                        <Button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            size="sm"
                            variant={tab === key ? 'default' : 'outline'}
                            onClick={() => setTab(key)}
                        >
                            {label}
                        </Button>
                    ))}
                </div>

                {tab === 'sales' ? (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="pf-from">Du</Label>
                                <Input id="pf-from" type="date" value={filters.from} onChange={(e) => filter('from', e.target.value)} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pf-to">Au</Label>
                                <Input id="pf-to" type="date" value={filters.to} onChange={(e) => filter('to', e.target.value)} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pf-direction">Sens</Label>
                                <select
                                    id="pf-direction"
                                    className={SELECT}
                                    value={filters.direction ?? ''}
                                    onChange={(e) => filter('direction', e.target.value)}
                                >
                                    <option value="">Tous</option>
                                    <option value="subcontracting">Sous-traitance</option>
                                    <option value="resale">Revente</option>
                                </select>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pf-partner">Partenaire</Label>
                                <select
                                    id="pf-partner"
                                    className={SELECT}
                                    value={filters.partner ?? ''}
                                    onChange={(e) => filter('partner', e.target.value)}
                                >
                                    <option value="">Tous</option>
                                    {partner_options.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pf-offer">Formation</Label>
                                <select
                                    id="pf-offer"
                                    className={SELECT}
                                    value={filters.offer ?? ''}
                                    onChange={(e) => filter('offer', e.target.value)}
                                >
                                    <option value="">Toutes</option>
                                    {offer_rows.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pf-client">Client</Label>
                                <select
                                    id="pf-client"
                                    className={SELECT}
                                    value={
                                        filters.organisation
                                            ? `organisation:${filters.organisation}`
                                            : filters.person
                                              ? `person:${filters.person}`
                                              : ''
                                    }
                                    onChange={(e) => {
                                        const [kind, id] = e.target.value.split(':');
                                        const next = {
                                            ...filters,
                                            organisation: kind === 'organisation' ? id : null,
                                            person: kind === 'person' ? id : null,
                                        };
                                        router.get(route('crm.partners.index'), Object.fromEntries(Object.entries(next).filter(([, v]) => v)), {
                                            preserveScroll: true,
                                            preserveState: true,
                                            replace: true,
                                        });
                                    }}
                                >
                                    <option value="">Tous</option>
                                    {client_options.map((c) => (
                                        <option key={`${c.kind}:${c.id}`} value={`${c.kind}:${c.id}`}>
                                            {c.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="pf-das">DAS</Label>
                                <select id="pf-das" className={SELECT} value={filters.das ?? ''} onChange={(e) => filter('das', e.target.value)}>
                                    <option value="">Tous</option>
                                    {das_options.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Stat
                                label="Prix de vente"
                                value={formatCentsWhole(totals.sale_cents)}
                                hint={`${totals.count} mouvement${totals.count > 1 ? 's' : ''}`}
                            />
                            <Stat
                                label="Part des partenaires"
                                value={formatCentsWhole(totals.share_cents)}
                                hint={`Frais : ${formatCentsWhole(totals.fees_cents)}`}
                            />
                            <Stat label="CA de l'organisme (marge)" value={formatCentsWhole(totals.margin_cents)} />
                            <Stat
                                label="Dont facturé par"
                                value={`${formatCentsWhole(totals.us_margin_cents)} · ${formatCentsWhole(totals.partner_margin_cents)}`}
                                hint="l'organisme · les partenaires"
                            />
                        </div>

                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2 font-semibold">Date</th>
                                        <th className="px-3 py-2 font-semibold">Formation</th>
                                        <th className="px-3 py-2 font-semibold">Client</th>
                                        <th className="px-3 py-2 text-right font-semibold">Quantité</th>
                                        <th className="px-3 py-2 text-right font-semibold">Prix de vente</th>
                                        <th className="px-3 py-2 text-right font-semibold">Part partenaire</th>
                                        <th className="px-3 py-2 text-right font-semibold">Frais</th>
                                        <th className="px-3 py-2 text-right font-semibold">Marge</th>
                                        <th className="px-3 py-2 text-right font-semibold">Taux de marque</th>
                                        <th className="px-3 py-2 text-right font-semibold">Taux de marge</th>
                                        {can.manage && <th className="px-3 py-2" aria-label="Actions" />}
                                    </tr>
                                </thead>
                                <tbody>
                                    {sale_rows.length === 0 && (
                                        <tr>
                                            <td colSpan={can.manage ? 11 : 10} className="text-muted-foreground px-3 py-6 text-center">
                                                Aucun mouvement sur cette période.
                                            </td>
                                        </tr>
                                    )}
                                    {sale_rows.map((s) => (
                                        <tr key={s.id} className="border-t align-top">
                                            <td className="px-3 py-2 whitespace-nowrap">{formatDay(s.performed_on)}</td>
                                            <td className="px-3 py-2">
                                                <span className="block">{s.label}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {s.partner} · {DIRECTIONS[s.direction]}
                                                    {s.direction === 'resale'
                                                        ? s.invoiced_by === 'partner'
                                                            ? ' · facturé par le revendeur'
                                                            : " · facturé par l'organisme"
                                                        : ''}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2">{s.client ?? '-'}</td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                                {quantity.format(Number(s.quantity))}
                                                {s.unit ? ` ${s.unit.toLowerCase()}` : ''}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">{formatCents(s.sale_cents)}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatCents(s.share_cents)}
                                                {s.actual && s.share_cents !== s.planned_share_cents && (
                                                    <span className="text-muted-foreground block text-xs">
                                                        prévu {formatCents(s.planned_share_cents)}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">{formatCents(s.fees_cents)}</td>
                                            <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                {formatCents(s.margin_cents)}
                                                <Badge variant={s.actual ? 'default' : 'outline'} className="ml-2 font-normal">
                                                    {s.actual ? 'Réelle' : 'Prévue'}
                                                </Badge>
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {s.markup_rate === null ? '—' : `${s.markup_rate} %`}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {s.margin_rate === null ? '—' : `${s.margin_rate} %`}
                                            </td>
                                            {can.manage && (
                                                <td className="px-3 py-2 text-right whitespace-nowrap">
                                                    <Button type="button" size="sm" variant="ghost" onClick={() => setActual(s)}>
                                                        Saisir le réel
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label="Modifier le mouvement"
                                                        onClick={() => setSaleDialog({ open: true, sale: s })}
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label="Supprimer le mouvement"
                                                        onClick={() => removeSale(s)}
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            Marge = prix de vente − part du partenaire − frais. Taux de marque = marge ÷ prix de vente ; taux de marge = marge ÷ (part
                            du partenaire + frais). La marge n'est pas à ajouter au CA signé : une sous-traitance liée à un devis y compte déjà pour
                            son prix complet.
                        </p>
                    </>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-semibold">Formation</th>
                                    <th className="px-3 py-2 font-semibold">Partenaire</th>
                                    <th className="px-3 py-2 font-semibold">Sens</th>
                                    <th className="px-3 py-2 text-right font-semibold">Prix de vente HT</th>
                                    <th className="px-3 py-2 text-right font-semibold">Part du partenaire</th>
                                    <th className="px-3 py-2 font-semibold">DAS</th>
                                    {can.manage_offers && <th className="px-3 py-2" aria-label="Actions" />}
                                </tr>
                            </thead>
                            <tbody>
                                {offer_rows.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="text-muted-foreground px-3 py-6 text-center">
                                            Aucune formation partenaire.
                                        </td>
                                    </tr>
                                )}
                                {offer_rows.map((o) => (
                                    <tr key={o.id} className="border-t">
                                        <td className="px-3 py-2">
                                            {o.label}
                                            {o.archived && (
                                                <Badge variant="outline" className="ml-2 font-normal">
                                                    Archivée
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">{o.partner}</td>
                                        <td className="px-3 py-2">
                                            {DIRECTIONS[o.direction]}
                                            {o.direction === 'resale' && (
                                                <span className="text-muted-foreground block text-xs">
                                                    {o.invoiced_by === 'partner' ? 'facturé par le revendeur' : "facturé par l'organisme"}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {formatCents(o.unit_price_cents)}
                                            {o.unit ? ` / ${o.unit.toLowerCase()}` : ''}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {shareLabel(o.share_mode, o.share_amount_cents, o.share_rate_bp, o.unit, formatCents)}
                                        </td>
                                        <td className="px-3 py-2">{o.das ?? '-'}</td>
                                        {can.manage_offers && (
                                            <td className="px-3 py-2 text-right whitespace-nowrap">
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label="Modifier la formation"
                                                    onClick={() => setOfferDialog({ open: true, offer: o })}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                                {!o.archived && (
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label="Supprimer ou archiver la formation"
                                                        onClick={() => removeOffer(o)}
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </Button>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {can.manage_offers && <PartnerOfferDeleteDialog offer={retiring} canDelete={can.delete_offers} onClose={() => setRetiring(null)} />}
            {can.manage_offers && (
                <PartnerOfferDialog
                    open={offerDialog.open}
                    offer={offerDialog.offer}
                    partners={partner_options}
                    units={unit_options}
                    das={das_options}
                    onClose={() => setOfferDialog({ open: false, offer: null })}
                />
            )}
            {can.manage && (
                <>
                    <PartnerSaleDialog
                        open={saleDialog.open}
                        sale={saleDialog.sale}
                        offers={offer_rows}
                        das={das_options}
                        users={user_options}
                        onClose={() => setSaleDialog({ open: false, sale: null })}
                    />
                    <PartnerActualDialog open={actual !== null} sale={actual} onClose={() => setActual(null)} />
                </>
            )}
        </AppLayout>
    );
}
