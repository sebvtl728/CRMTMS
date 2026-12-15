import { BillingSection, type Billing } from '@/components/marches/billing-section';
import { commitmentStateVariant } from '@/components/marches/commitment-state';
import { LotOrientationSection, type LotOrientation } from '@/components/marches/lot-orientation';
import { AttachSession, LotDialog, type LotFields } from '@/components/marches/lots-editor';
import { LotOrders, OrderDialog, type LotConsumption, type Order, type QuantityLabels } from '@/components/marches/orders';
import { PlacesBadge, PlacesBar, PlacesDetail, type PlaceCounts } from '@/components/marches/places-badge';
import { RegionEntryFormDialog } from '@/components/marches/region-entry-form-dialog';
import { RegionExportDialog } from '@/components/marches/region-export-dialog';
import { RegionLotTrainees, type RegionLotLine } from '@/components/marches/region-lot-trainees';
import { type Option } from '@/components/qualite/register-fields';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Download, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Commitment {
    id: string;
    title: string;
    reference: string | null;
    type: string | null;
    buyer: string | null;
    das: string | null;
    billing_mode: string | null;
    responsible: string | null;
    starts_on: string;
    ends_on: string;
    max_amount: string | null;
    max_amount_cents: number | null;
    ordered_amount_cents: number;
    notes: string | null;
    state: 'upcoming' | 'current' | 'ended';
    state_label: string;
    places: PlaceCounts;
    consumption_label: QuantityLabels;
    own_role: string | null;
    members: { label: string; role: string | null; share: string | null }[];
    tender: { opportunity_id: string; reference: string | null } | null;
    region_export: boolean;
}

interface Lot extends LotFields {
    unit_price_label: string | null;
    pricing_unit: string | null;
    covered_trainings: { id: string; title: string }[];
    counts: PlaceCounts;
    unit: string | null;
    hours_label: string | null;
    sessions: {
        id: string;
        label: string;
        starts_on: string;
        ends_on: string;
        capacity: number | null;
        planned_hours: string | null;
        unfunded: number;
    }[];
    fundings: { id: string; dossier_id: string; dossier_number: string | null; status: string; trainees: number; funder_changed: boolean }[];
    orders: Order[];
    consumption: LotConsumption;
    orientation: LotOrientation;
    region: RegionLotLine[] | null;
}

/** Marchés publics › a commitment: its lots, their places, sessions and fundings. */
export default function CommitmentShow({
    commitment,
    alerts,
    lots,
    options,
    can,
    billing,
}: {
    commitment: Commitment;
    billing: Billing;
    alerts: { kind: 'overrun' | 'ending'; label: string }[];
    lots: Lot[];
    options: { pricing_units: Option[]; training_choices: Option[]; region_objectives: Option[]; session_units: string[]; bill_to: Option[] };
    can: { manage: boolean };
}) {
    const [editing, setEditing] = useState<Lot | 'new' | null>(null);
    const [ordering, setOrdering] = useState<{ lotId: string; order: Order | null } | null>(null);
    const [attaching, setAttaching] = useState<Lot | null>(null);
    const [regionExport, setRegionExport] = useState(false);
    const [regionForm, setRegionForm] = useState<RegionLotLine | null>(null);
    const orderLot = lots.find((l) => l.id === ordering?.lotId);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Marchés publics', href: '/marches' },
        { title: commitment.title, href: `/marches/${commitment.id}` },
    ];
    const remove = (url: string, question: string) => {
        if (window.confirm(question)) router.delete(url, { preserveScroll: true, onSuccess: () => router.flushAll() });
    };

    const facts: [string, string | null][] = [
        ['Acheteur', commitment.buyer],
        ['Période', `${formatDate(commitment.starts_on)} au ${formatDate(commitment.ends_on)}`],
        ['Montant maximum HT', commitment.max_amount],
        ['DAS', commitment.das],
        ['Mode de facturation', commitment.billing_mode],
        ['Responsable', commitment.responsible],
    ];
    const groupement = [
        commitment.own_role ? `Organisme : ${commitment.own_role}` : null,
        ...commitment.members.map((m) => [m.label, m.role, m.share ? `${m.share.replace('.', ',')} %` : null].filter(Boolean).join(' · ')),
    ].filter(Boolean);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={commitment.title} />
            <div className="flex flex-col gap-8 p-4">
                <div className="flex flex-col gap-4">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-3">
                                <h2 className="text-3xl font-semibold">{commitment.title}</h2>
                                <Badge variant={commitmentStateVariant(commitment.state)}>{commitment.state_label}</Badge>
                            </div>
                            <p className="text-muted-foreground">
                                {[commitment.type, commitment.reference && `N° ${commitment.reference}`].filter(Boolean).join(' · ')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline">
                                        <Download className="h-4 w-4" />
                                        Exporter
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem asChild>
                                        <a href={`/marches/${commitment.id}/bilan.pdf`} target="_blank" rel="noopener">
                                            Bilan (PDF)
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a href={`/marches/${commitment.id}/bilan.csv`}>Bilan (CSV)</a>
                                    </DropdownMenuItem>
                                    {can.manage && (
                                        <DropdownMenuItem asChild>
                                            <a href={`/marches/${commitment.id}/stagiaires.csv`}>Liste des stagiaires (CSV)</a>
                                        </DropdownMenuItem>
                                    )}
                                    {can.manage && commitment.region_export && (
                                        <DropdownMenuItem onSelect={() => setRegionExport(true)}>Fichier d'import Région</DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                            {can.manage && (
                                <>
                                    <Button variant="outline" asChild>
                                        <Link href={`/marches/${commitment.id}/edit`}>
                                            <Pencil className="h-4 w-4" />
                                            Modifier
                                        </Link>
                                    </Button>
                                    <Button variant="ghost" onClick={() => remove(`/marches/${commitment.id}`, 'Supprimer cet engagement ?')}>
                                        <Trash2 className="h-4 w-4" />
                                        Supprimer
                                    </Button>
                                </>
                            )}
                        </div>
                    </div>

                    <section aria-label="Informations" className="bg-muted grid gap-3 rounded-lg p-4">
                        <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                            {facts.map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground">{label}</dt>
                                    <dd className="tabular-nums">{value ?? '-'}</dd>
                                </div>
                            ))}
                            {groupement.length > 0 && (
                                <div className="sm:col-span-2">
                                    <dt className="text-muted-foreground">Groupement</dt>
                                    <dd>{groupement.join(' ; ')}</dd>
                                </div>
                            )}
                            {commitment.tender && (
                                <div>
                                    <dt className="text-muted-foreground">Appel d’offres</dt>
                                    <dd>
                                        <Link
                                            href={`/crm/opportunities/${commitment.tender.opportunity_id}`}
                                            className="text-primary hover:underline"
                                        >
                                            {commitment.tender.reference ?? 'Voir l’appel d’offres'}
                                        </Link>
                                    </dd>
                                </div>
                            )}
                        </dl>
                        {commitment.notes && <p className="border-t pt-3 text-sm whitespace-pre-line">{commitment.notes}</p>}
                    </section>

                    {alerts.length > 0 && (
                        <Alert variant="destructive">
                            <AlertTriangle className="h-4 w-4" />
                            <AlertTitle>Alertes</AlertTitle>
                            <AlertDescription>
                                <ul className="grid gap-1">
                                    {alerts.map((a) => (
                                        <li key={a.label}>{a.label}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}

                    <nav aria-label="Sur cette page" className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">Aller à :</span>
                        <a href="#places" className="text-primary hover:underline">
                            Places
                        </a>
                        <span className="text-muted-foreground" aria-hidden>
                            ·
                        </span>
                        {lots.map((lot) => (
                            <a key={lot.id} href={`#lot-${lot.id}`} className="bg-muted hover:bg-accent rounded-full px-3 py-1">
                                Lot {lot.number} <span className="text-muted-foreground">· </span>
                                <PlacesBadge counts={lot.counts} />
                            </a>
                        ))}
                        <span className="text-muted-foreground" aria-hidden>
                            ·
                        </span>
                        <a href="#facturation" className="text-primary hover:underline">
                            Facturation
                        </a>
                    </nav>
                </div>

                <section id="places" className="grid scroll-mt-20 gap-3" aria-labelledby="places-title">
                    <h2 id="places-title" className="text-xl font-semibold">
                        Places de l’engagement
                    </h2>
                    <PlacesDetail counts={commitment.places} />
                    <p className="text-muted-foreground text-sm">
                        Consommé : {commitment.consumption_label.hours ?? '—'} réalisées ·{' '}
                        {commitment.consumption_label.amount ?? 'montant non calculé'}
                    </p>
                </section>

                <section className="grid gap-4" aria-labelledby="lots-title">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="lots-title" className="text-xl font-semibold">
                            Lots <span className="text-muted-foreground font-normal">({lots.length})</span>
                        </h2>
                        {can.manage && (
                            <Button variant="outline" onClick={() => setEditing('new')}>
                                <Plus className="h-4 w-4" />
                                Ajouter un lot
                            </Button>
                        )}
                    </div>
                    {lots.map((lot) => (
                        <article key={lot.id} id={`lot-${lot.id}`} className="grid scroll-mt-20 gap-4 rounded-lg border p-6">
                            <header className="grid gap-3">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="grid gap-1">
                                        <h3 className="text-lg font-semibold">
                                            Lot {lot.number} : {lot.title}
                                        </h3>
                                        <p className="text-muted-foreground text-sm">
                                            {[
                                                lot.unit_price_label && `${lot.unit_price_label}${lot.pricing_unit ? ` / ${lot.pricing_unit}` : ''}`,
                                                lot.covered_trainings.length === 0
                                                    ? 'Toute formation'
                                                    : lot.covered_trainings.map((t) => t.title).join(', '),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    {can.manage && (
                                        <div className="flex items-center gap-1">
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => setEditing(lot)}
                                                aria-label={`Modifier le lot ${lot.number}`}
                                            >
                                                <Pencil className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => remove(`/marches/${commitment.id}/lots/${lot.id}`, `Supprimer le lot ${lot.number} ?`)}
                                                aria-label={`Supprimer le lot ${lot.number}`}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    )}
                                </div>
                                <div className="grid gap-1">
                                    <div className="flex items-baseline justify-between gap-2 text-sm">
                                        <span className="font-semibold">Places</span>
                                        <PlacesBadge counts={lot.counts} />
                                    </div>
                                    <PlacesBar counts={lot.counts} />
                                </div>
                                <dl className="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                                    <div>
                                        <dt className="text-muted-foreground">Entrées</dt>
                                        <dd className="tabular-nums">
                                            {lot.counts.entered}
                                            {lot.counts.abandoned > 0 && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    dont {lot.counts.abandoned} abandon{lot.counts.abandoned > 1 ? 's' : ''}
                                                </span>
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">En attente</dt>
                                        <dd className="tabular-nums">{lot.counts.waitlisted}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Heures réalisées</dt>
                                        <dd className="tabular-nums">
                                            {lot.consumption.total_label.hours ?? '—'}
                                            {lot.hours_label && <span className="text-muted-foreground"> / {lot.hours_label}</span>}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Heures prévues</dt>
                                        <dd className="tabular-nums">{lot.consumption.planned_label.hours ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Montant consommé</dt>
                                        <dd className="tabular-nums">{lot.consumption.total_label.amount ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">Montant prévu</dt>
                                        <dd className="tabular-nums">{lot.consumption.planned_label.amount ?? '—'}</dd>
                                    </div>
                                </dl>
                            </header>

                            {lot.consumption.sessions_label && (
                                <p className="text-sm">
                                    <span className="text-muted-foreground">Sessions : </span>
                                    {lot.consumption.sessions_label}
                                </p>
                            )}
                            <section className="grid gap-2 border-t pt-4" aria-label={`Bons de commande du lot ${lot.number}`}>
                                <LotOrders
                                    commitmentId={commitment.id}
                                    lotId={lot.id}
                                    orders={lot.orders}
                                    consumption={lot.consumption}
                                    canManage={can.manage}
                                    onEdit={(order) => setOrdering({ lotId: lot.id, order })}
                                    onDelete={remove}
                                />
                            </section>

                            <LotOrientationSection lotNumber={lot.number} orientation={lot.orientation} />

                            {lot.region && (
                                <section className="border-t pt-4" aria-label={`Fiches Région du lot ${lot.number}`}>
                                    <RegionLotTrainees
                                        commitmentId={commitment.id}
                                        lotId={lot.id}
                                        lotNumber={lot.number}
                                        lines={lot.region}
                                        canManage={can.manage}
                                    />
                                </section>
                            )}

                            <section className="grid gap-2 border-t pt-4" aria-label={`Sessions du lot ${lot.number}`}>
                                <div className="flex items-center justify-between gap-2">
                                    <h4 className="text-sm font-semibold">
                                        Sessions <span className="text-muted-foreground font-normal">({lot.sessions.length})</span>
                                    </h4>
                                    {can.manage && (
                                        <Button size="sm" variant="outline" onClick={() => setAttaching(lot)}>
                                            <Plus className="h-4 w-4" />
                                            Rattacher une session
                                        </Button>
                                    )}
                                </div>
                                {lot.sessions.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">Aucune session rattachée.</p>
                                ) : (
                                    <ul className="grid gap-1 text-sm">
                                        {lot.sessions.map((s) => (
                                            <li key={s.id} className="flex flex-wrap items-center justify-between gap-2">
                                                <span>
                                                    <Link href={`/sessions/${s.id}`} className="text-primary hover:underline">
                                                        {s.label}
                                                    </Link>{' '}
                                                    <span className="text-muted-foreground">
                                                        {formatDate(s.starts_on)} au {formatDate(s.ends_on)}
                                                    </span>
                                                    {s.unfunded > 0 && (
                                                        <span className="text-destructive ml-2 inline-flex items-center gap-1">
                                                            <AlertTriangle className="h-4 w-4" />
                                                            {s.unfunded} stagiaire{s.unfunded > 1 ? 's' : ''} sans financement du marché
                                                        </span>
                                                    )}
                                                </span>
                                                {can.manage && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            remove(`/marches/${commitment.id}/sessions/${s.id}`, 'Détacher cette session du lot ?')
                                                        }
                                                    >
                                                        Détacher
                                                    </Button>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>

                            <section className="grid gap-2 border-t pt-4" aria-label={`Financements du lot ${lot.number}`}>
                                <h4 className="text-sm font-semibold">
                                    Financements <span className="text-muted-foreground font-normal">({lot.fundings.length})</span>
                                </h4>
                                {lot.fundings.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">
                                        Aucun financement rattaché. Inscrivez les stagiaires par « Inscrire » sur une session du lot : ils sont
                                        financés par le marché ; pour les inscrits d’avant, « Financer les stagiaires par ce marché » sur la session.
                                    </p>
                                ) : (
                                    <ul className="grid gap-1 text-sm">
                                        {lot.fundings.map((f) => (
                                            <li key={f.id} className="flex flex-wrap items-center justify-between gap-2">
                                                <span>
                                                    <Link href={`/dossiers/${f.dossier_id}`} className="text-primary hover:underline">
                                                        Dossier {f.dossier_number ?? ''}
                                                    </Link>{' '}
                                                    <span className="text-muted-foreground">
                                                        {f.trainees} stagiaire{f.trainees > 1 ? 's' : ''}
                                                        {f.status === 'refused' && ' · refusé, non compté'}
                                                        {f.funder_changed && ' · financeur changé, non compté'}
                                                    </span>
                                                </span>
                                                {can.manage && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            remove(`/marches/${commitment.id}/fundings/${f.id}`, 'Détacher ce financement du lot ?')
                                                        }
                                                    >
                                                        Détacher
                                                    </Button>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        </article>
                    ))}
                </section>

                <BillingSection commitmentId={commitment.id} billing={billing} canManage={can.manage} />
            </div>
            <LotDialog
                commitmentId={commitment.id}
                lot={editing === 'new' ? null : editing}
                open={editing !== null}
                onClose={() => setEditing(null)}
                options={options}
                regionExport={commitment.region_export}
            />
            <Dialog open={attaching !== null} onOpenChange={(o) => !o && setAttaching(null)}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Rattacher une session{attaching ? ` au lot ${attaching.number}` : ''}</DialogTitle>
                        <DialogDescription>
                            La formation de la session doit être couverte par le lot. Une session ne relève que d’un seul lot.
                        </DialogDescription>
                    </DialogHeader>
                    {attaching && (
                        <AttachSession
                            commitmentId={commitment.id}
                            lotId={attaching.id}
                            exclude={attaching.sessions.map((s) => s.id)}
                            trainingIds={attaching.training_ids}
                            onDone={() => setAttaching(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
            <OrderDialog
                commitmentId={commitment.id}
                lotId={ordering?.lotId ?? null}
                order={ordering?.order ?? null}
                open={ordering !== null}
                onClose={() => setOrdering(null)}
                sessions={orderLot?.sessions ?? []}
                unit={orderLot?.unit ?? null}
                unitPrice={orderLot?.unit_price ?? null}
                billTo={options.bill_to}
                remainingCents={
                    commitment.max_amount_cents === null
                        ? null
                        : commitment.max_amount_cents -
                          commitment.ordered_amount_cents +
                          Math.round(Number((ordering?.order?.amount ?? '0').replace(/[\s\u00A0\u202F]/g, '').replace(',', '.')) * 100)
                }
            />
            {regionExport && (
                <RegionExportDialog
                    commitmentId={commitment.id}
                    lotId={null}
                    title="Tous les lots"
                    lines={lots.flatMap((l) => l.region ?? [])}
                    open
                    onClose={() => setRegionExport(false)}
                    onOpenForm={(l) => {
                        setRegionExport(false);
                        setRegionForm(l);
                    }}
                />
            )}
            {regionForm && (
                <RegionEntryFormDialog
                    dossierId={regionForm.dossier_id}
                    enrolmentId={regionForm.enrolment_id}
                    name={regionForm.name}
                    open
                    onClose={() => setRegionForm(null)}
                />
            )}
        </AppLayout>
    );
}
