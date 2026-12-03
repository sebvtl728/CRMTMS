import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDay } from '@/lib/crm';
import { formatCents } from '@/lib/revenue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Rules {
    pays_directly: boolean;
    chorus_pro: boolean;
    chorus_siret: string | null;
    chorus_service_code: string | null;
    payment_terms_days: number | null;
    required_documents: string | null;
    billing_contact_name: string | null;
    billing_contact_email: string | null;
    billing_contact_phone: string | null;
    notes: string | null;
}

interface FundingRow {
    id: string;
    dossier_id: string;
    dossier_number: string;
    status: string;
    status_label: string;
    amount_cents: number;
    agreement_number: string | null;
    agreed_on: string | null;
    pays_directly: boolean;
}

interface InvoiceRow {
    id: string;
    number: string;
    kind: 'invoice' | 'credit_note';
    issued_on: string | null;
    due_on: string | null;
    ttc_cents: number;
    remaining_cents: number | null;
    overdue: boolean;
    dossier: { id: string; number: string | null } | null;
}

interface Props {
    funder: { id: string; name: string; siret: string | null; types: string[]; can_open: boolean };
    balance: {
        agreed_cents: number;
        dossier_count: number;
        billed_cents: number;
        paid_cents: number;
        remaining_cents: number;
        overdue_cents: number;
        invoices: number;
    };
    rules: Rules;
    has_rules: boolean;
    funding_rows: FundingRow[];
    invoices: InvoiceRow[];
    can: { manage: boolean };
}

/** Finance › Financeurs › one funder: what it owes, its billing rules, its fundings and invoices. */
export default function FunderShow({ funder, balance, rules, has_rules, funding_rows: fundings, invoices, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Financeurs', href: '/finance/funders' },
        { title: funder.name, href: route('finance.funders.show', funder.id) },
    ];

    const figures: { label: string; cents: number; hint?: string; alert?: boolean }[] = [
        { label: 'Accordé (HT)', cents: balance.agreed_cents, hint: `${balance.dossier_count} dossier${balance.dossier_count > 1 ? 's' : ''}` },
        { label: 'Facturé', cents: balance.billed_cents, hint: `${balance.invoices} facture${balance.invoices > 1 ? 's' : ''}` },
        { label: 'Encaissé', cents: balance.paid_cents },
        { label: 'Reste dû', cents: balance.remaining_cents },
        { label: 'En retard', cents: balance.overdue_cents, alert: balance.overdue_cents > 0 },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={funder.name} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        title={funder.name}
                        description={[funder.types.join(', '), funder.siret ? `SIRET ${funder.siret}` : null].filter(Boolean).join(' · ')}
                    />
                    {funder.can_open && (
                        <Button variant="outline" asChild>
                            <Link href={route('crm.organisations.show', funder.id)}>
                                <ExternalLink className="h-4 w-4" />
                                Ouvrir la fiche
                            </Link>
                        </Button>
                    )}
                </div>

                <section aria-label="Encours" className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    {figures.map((f) => (
                        <Card key={f.label} className="gap-1 py-4">
                            <CardHeader className="px-4">
                                <CardTitle className="text-muted-foreground text-xs font-normal">{f.label}</CardTitle>
                            </CardHeader>
                            <CardContent className="px-4">
                                <p className={`text-xl font-semibold tabular-nums ${f.alert ? 'text-destructive' : ''}`}>{formatCents(f.cents)}</p>
                                {f.hint && <p className="text-muted-foreground text-xs">{f.hint}</p>}
                            </CardContent>
                        </Card>
                    ))}
                </section>

                <RulesForm funderId={funder.id} rules={rules} hasRules={has_rules} canManage={can.manage} />

                <section aria-labelledby="fundings-title" className="grid gap-2">
                    <h2 id="fundings-title" className="text-base font-semibold">
                        Financements
                    </h2>
                    {fundings.length === 0 ? (
                        <p className="text-muted-foreground rounded-xl border p-4 text-sm">Aucun financement de ce financeur sur un dossier.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Dossier</th>
                                        <th className="px-3 py-2 font-medium">État</th>
                                        <th className="px-3 py-2 font-medium">N° de prise en charge</th>
                                        <th className="px-3 py-2 font-medium">Paie l’organisme</th>
                                        <th className="px-3 py-2 text-right font-medium">Montant HT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {fundings.map((f) => (
                                        <tr key={f.id} className="border-t">
                                            <td className="px-3 py-2">
                                                <Link href={route('dossiers.show', f.dossier_id)} className="font-medium hover:underline">
                                                    {f.dossier_number}
                                                </Link>
                                            </td>
                                            <td className="px-3 py-2">
                                                <Badge
                                                    variant={f.status === 'agreed' ? 'default' : f.status === 'refused' ? 'destructive' : 'outline'}
                                                >
                                                    {f.status_label}
                                                </Badge>
                                            </td>
                                            <td className="px-3 py-2">{f.agreement_number ?? '-'}</td>
                                            <td className="px-3 py-2">{f.pays_directly ? 'Oui' : 'Non, rembourse le client'}</td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{formatCents(f.amount_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section aria-labelledby="invoices-title" className="grid gap-2">
                    <h2 id="invoices-title" className="text-base font-semibold">
                        Factures et avoirs
                    </h2>
                    {invoices.length === 0 ? (
                        <p className="text-muted-foreground rounded-xl border p-4 text-sm">Aucune facture émise pour ce financeur.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Numéro</th>
                                        <th className="px-3 py-2 font-medium">Dossier</th>
                                        <th className="px-3 py-2 font-medium">Émise le</th>
                                        <th className="px-3 py-2 font-medium">Échéance</th>
                                        <th className="px-3 py-2 text-right font-medium">TTC</th>
                                        <th className="px-3 py-2 text-right font-medium">Reste dû</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {invoices.map((i) => (
                                        <tr key={i.id} className="border-t">
                                            <td className="px-3 py-2">
                                                <Link href={route('finance.invoices.show', i.id)} className="font-medium hover:underline">
                                                    {i.kind === 'credit_note' ? `Avoir ${i.number}` : i.number}
                                                </Link>
                                            </td>
                                            <td className="px-3 py-2">
                                                {i.dossier ? (
                                                    <Link href={route('dossiers.show', i.dossier.id)} className="hover:underline">
                                                        {i.dossier.number ?? '-'}
                                                    </Link>
                                                ) : (
                                                    'Facture libre'
                                                )}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">{formatDay(i.issued_on)}</td>
                                            <td className={`px-3 py-2 whitespace-nowrap ${i.overdue ? 'text-destructive font-medium' : ''}`}>
                                                {i.kind === 'invoice' ? formatDay(i.due_on) : '-'}
                                                {i.overdue && ' (en retard)'}
                                            </td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{formatCents(i.ttc_cents)}</td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                                {i.remaining_cents === null ? '-' : formatCents(i.remaining_cents)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

function RulesForm({ funderId, rules, hasRules, canManage }: { funderId: string; rules: Rules; hasRules: boolean; canManage: boolean }) {
    const { data, setData, setDefaults, put, processing, errors, isDirty } = useForm({
        pays_directly: rules.pays_directly,
        chorus_pro: rules.chorus_pro,
        chorus_siret: rules.chorus_siret ?? '',
        chorus_service_code: rules.chorus_service_code ?? '',
        payment_terms_days: rules.payment_terms_days === null ? '' : String(rules.payment_terms_days),
        required_documents: rules.required_documents ?? '',
        billing_contact_name: rules.billing_contact_name ?? '',
        billing_contact_email: rules.billing_contact_email ?? '',
        billing_contact_phone: rules.billing_contact_phone ?? '',
        notes: rules.notes ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('finance.funders.update', funderId), { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const textArea =
        'border-input bg-background focus-visible:ring-ring min-h-20 rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none disabled:opacity-60';

    return (
        <form onSubmit={submit} aria-labelledby="rules-title" className="grid gap-4 rounded-xl border p-4">
            <div>
                <h2 id="rules-title" className="text-base font-semibold">
                    Règles de facturation
                </h2>
                <p className="text-muted-foreground text-sm">
                    {hasRules ? 'Reprises' : 'Par défaut, reprises'} sur chaque nouveau financement et sur les factures de ce financeur.
                </p>
            </div>

            <fieldset disabled={!canManage} className="grid gap-4 md:grid-cols-2">
                <Label className="flex items-start gap-2 font-normal">
                    <Checkbox checked={data.pays_directly} onCheckedChange={(v) => setData('pays_directly', v === true)} disabled={!canManage} />
                    <span>
                        Paie directement l’organisme
                        <span className="text-muted-foreground block text-xs">Sinon, il rembourse le client, qui reçoit la facture.</span>
                    </span>
                </Label>
                <Label className="flex items-start gap-2 font-normal">
                    <Checkbox checked={data.chorus_pro} onCheckedChange={(v) => setData('chorus_pro', v === true)} disabled={!canManage} />
                    <span>
                        Dépôt sur Chorus Pro
                        <span className="text-muted-foreground block text-xs">
                            Le code service et le n° de prise en charge sont repris sur la facture.
                        </span>
                    </span>
                </Label>

                {data.chorus_pro && (
                    <>
                        <div className="grid gap-1">
                            <Label htmlFor="chorus_siret">SIRET sur Chorus Pro</Label>
                            <Input
                                id="chorus_siret"
                                inputMode="numeric"
                                value={data.chorus_siret}
                                onChange={(e) => setData('chorus_siret', e.target.value)}
                            />
                            <InputError message={errors.chorus_siret} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="chorus_service_code">Code service</Label>
                            <Input
                                id="chorus_service_code"
                                value={data.chorus_service_code}
                                onChange={(e) => setData('chorus_service_code', e.target.value)}
                            />
                            <InputError message={errors.chorus_service_code} />
                        </div>
                    </>
                )}

                <div className="grid gap-1">
                    <Label htmlFor="payment_terms_days">Délai de paiement (jours)</Label>
                    <Input
                        id="payment_terms_days"
                        type="number"
                        min={0}
                        max={120}
                        placeholder="Celui de la société"
                        value={data.payment_terms_days}
                        onChange={(e) => setData('payment_terms_days', e.target.value)}
                    />
                    <InputError message={errors.payment_terms_days} />
                </div>

                <div className="grid gap-1 md:col-span-2">
                    <Label htmlFor="required_documents">Pièces à joindre aux factures</Label>
                    <textarea
                        id="required_documents"
                        className={textArea}
                        placeholder="Ex. feuilles d’émargement, certificat de réalisation…"
                        value={data.required_documents}
                        onChange={(e) => setData('required_documents', e.target.value)}
                    />
                    <InputError message={errors.required_documents} />
                </div>

                <div className="grid gap-1">
                    <Label htmlFor="billing_contact_name">Contact facturation</Label>
                    <Input
                        id="billing_contact_name"
                        value={data.billing_contact_name}
                        onChange={(e) => setData('billing_contact_name', e.target.value)}
                    />
                    <InputError message={errors.billing_contact_name} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="billing_contact_email">E-mail de facturation</Label>
                    <Input
                        id="billing_contact_email"
                        type="email"
                        value={data.billing_contact_email}
                        onChange={(e) => setData('billing_contact_email', e.target.value)}
                    />
                    <p className="text-muted-foreground text-xs">Remplace l’e-mail de la fiche sur ses factures.</p>
                    <InputError message={errors.billing_contact_email} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="billing_contact_phone">Téléphone</Label>
                    <Input
                        id="billing_contact_phone"
                        value={data.billing_contact_phone}
                        onChange={(e) => setData('billing_contact_phone', e.target.value)}
                    />
                    <InputError message={errors.billing_contact_phone} />
                </div>
                <div className="grid gap-1 md:col-span-2">
                    <Label htmlFor="notes">Notes</Label>
                    <textarea id="notes" className={textArea} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    <InputError message={errors.notes} />
                </div>
            </fieldset>

            {canManage && (
                <div className="flex justify-end">
                    <Button type="submit" disabled={processing || !isDirty}>
                        Enregistrer
                    </Button>
                </div>
            )}
        </form>
    );
}
