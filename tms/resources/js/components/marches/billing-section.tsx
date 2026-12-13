import InputError from '@/components/input-error';
import { InstallmentsEditor, type Installment } from '@/components/marches/installments-editor';
import { Choice, Field, type Option } from '@/components/qualite/register-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { formatDate } from '@/lib/crm';
import { Link, useForm } from '@inertiajs/react';
import { AlertTriangle, FileText } from 'lucide-react';
import { useState, type FormEvent } from 'react';

type Kind = 'period' | 'places' | 'installment' | 'balance';

export interface BillingDocument {
    id: string;
    number: string | null;
    kind: 'invoice' | 'credit_note';
    status: string;
    issued_on: string | null;
    label: string | null;
    total_ht: string | null;
    remaining: string | null;
    url: string | null;
}

export interface Billing {
    mode: 'dossier' | 'lot_hours' | 'per_place' | 'schedule' | null;
    company_id: string | null;
    companies: Option[];
    can_bill: boolean;
    amounts_visible: boolean;
    actions: Kind[];
    documents: BillingDocument[];
    installments: Installment[];
    max_amount_set: boolean;
    warnings: string[];
}

const ACTION_LABELS: Record<Kind, string> = {
    period: 'Facturer une période',
    places: 'Facturer les places',
    installment: 'Facturer une échéance',
    balance: 'Facturer le solde',
};

const STATUS_LABELS: Record<string, string> = { draft: 'Brouillon', validated: 'Validée', sent: 'Envoyée' };

/** Marchés publics › a commitment › « Facturation » (M4): the pieces, what may be billed, the schedule. */
export function BillingSection({ commitmentId, billing, canManage }: { commitmentId: string; billing: Billing; canManage: boolean }) {
    const [kind, setKind] = useState<Kind | null>(null);
    const due = billing.installments.filter((i) => !i.invoiced);

    if (billing.mode === null || billing.mode === 'dossier') {
        return (
            <section id="facturation" className="grid scroll-mt-20 gap-2" aria-label="Facturation">
                <h2 className="text-xl font-semibold">Facturation</h2>
                <p className="text-muted-foreground text-sm">
                    {billing.mode === 'dossier'
                        ? 'Cet engagement se facture par dossier : chaque dossier rattaché porte la référence du marché sur sa facture.'
                        : 'Choisissez le mode de facturation de l’engagement pour le facturer.'}
                </p>
            </section>
        );
    }

    return (
        <section id="facturation" className="grid scroll-mt-20 gap-3" aria-label="Facturation">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-xl font-semibold">Facturation</h2>
                {billing.can_bill && (
                    <div className="flex flex-wrap gap-2">
                        {billing.actions
                            .filter((a) => a !== 'installment' || due.length > 0)
                            .map((a) => (
                                <Button key={a} variant="outline" size="sm" onClick={() => setKind(a)}>
                                    <FileText className="h-4 w-4" />
                                    {ACTION_LABELS[a]}
                                </Button>
                            ))}
                    </div>
                )}
            </div>

            {billing.warnings.length > 0 && (
                <ul className="grid gap-1 text-sm">
                    {billing.warnings.map((w) => (
                        <li key={w} className="text-destructive flex items-center gap-2">
                            <AlertTriangle className="h-4 w-4" />
                            {w}
                        </li>
                    ))}
                </ul>
            )}

            {billing.documents.length === 0 ? (
                <p className="text-muted-foreground bg-muted rounded-lg p-4 text-center text-sm">Aucune facture pour cet engagement.</p>
            ) : (
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="px-3 py-2.5 font-semibold">Pièce</th>
                                <th className="px-3 py-2.5 font-semibold">Objet</th>
                                <th className="px-3 py-2.5 font-semibold">État</th>
                                <th className="px-3 py-2.5 text-right font-semibold">Montant HT</th>
                                <th className="px-3 py-2.5 text-right font-semibold">Reste dû</th>
                            </tr>
                        </thead>
                        <tbody>
                            {billing.documents.map((d) => (
                                <tr key={d.id} className="hover:bg-muted/60 border-t">
                                    <td className="px-3 py-2.5">
                                        {d.url ? (
                                            <Link href={d.url} className="text-primary font-semibold hover:underline">
                                                {d.number ?? (d.kind === 'credit_note' ? 'Avoir (brouillon)' : 'Facture (brouillon)')}
                                            </Link>
                                        ) : (
                                            (d.number ?? 'Brouillon')
                                        )}
                                        {d.issued_on && <span className="text-muted-foreground"> · {formatDate(d.issued_on)}</span>}
                                    </td>
                                    <td className="px-3 py-2.5">{d.label ?? '-'}</td>
                                    <td className="px-3 py-2.5">
                                        <Badge variant={d.status === 'draft' ? 'outline' : 'secondary'}>
                                            {d.kind === 'credit_note' ? 'Avoir · ' : ''}
                                            {STATUS_LABELS[d.status] ?? d.status}
                                        </Badge>
                                    </td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{d.total_ht ?? '—'}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{d.remaining ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {!billing.amounts_visible && billing.documents.length > 0 && (
                <p className="text-muted-foreground text-sm">Les montants ne s’affichent qu’avec la lecture de toutes les factures.</p>
            )}

            {billing.mode === 'schedule' && (
                <InstallmentsEditor
                    commitmentId={commitmentId}
                    installments={billing.installments}
                    canManage={canManage}
                    maxAmountSet={billing.max_amount_set}
                />
            )}

            <BillDialog commitmentId={commitmentId} billing={billing} kind={kind} onClose={() => setKind(null)} />
        </section>
    );
}

function BillDialog({ commitmentId, billing, kind, onClose }: { commitmentId: string; billing: Billing; kind: Kind | null; onClose: () => void }) {
    const month = new Date().toISOString().slice(0, 7);
    const form = useForm({ kind: '', from: month, to: month, installment_id: '', company_id: billing.company_id ?? '' });
    const due: Option[] = billing.installments
        .filter((i) => !i.invoiced)
        .map((i) => ({ value: i.id, label: `${i.label} · ${formatDate(i.due_on)}` }));
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, kind: kind ?? '' }));
        form.post(`/marches/${commitmentId}/billing`, { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open={kind !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{kind ? ACTION_LABELS[kind] : ''}</DialogTitle>
                    <DialogDescription>
                        {kind === 'period' && 'Une facture par lot, une ligne par session : les heures des mois clôturés pas encore facturées.'}
                        {kind === 'places' && 'Une facture par lot : les places entrées pas encore facturées.'}
                        {kind === 'installment' && 'Une facture d’une ligne au montant de l’échéance.'}
                        {kind === 'balance' &&
                            'Le consommé (plafonné au montant maximum) moins les échéances facturées ; s’il est négatif, des avoirs sur les dernières échéances.'}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <div className="grid gap-3">
                        <Choice
                            id="billing-company"
                            label="Société qui facture"
                            value={form.data.company_id}
                            options={billing.companies}
                            onChange={(v) => form.setData('company_id', v)}
                            error={errors.company_id}
                            none="Choisir"
                        />
                        {kind === 'period' && (
                            <div className="grid grid-cols-2 gap-3">
                                <Field
                                    id="billing-from"
                                    label="Du mois"
                                    type="month"
                                    value={form.data.from}
                                    onChange={(v) => form.setData('from', v)}
                                    error={errors.from}
                                />
                                <Field
                                    id="billing-to"
                                    label="Au mois"
                                    type="month"
                                    value={form.data.to}
                                    onChange={(v) => form.setData('to', v)}
                                    error={errors.to}
                                />
                            </div>
                        )}
                        {kind === 'installment' && (
                            <Choice
                                id="billing-installment"
                                label="Échéance"
                                value={form.data.installment_id}
                                options={due}
                                onChange={(v) => form.setData('installment_id', v)}
                                error={errors.installment_id}
                                none="Choisir"
                            />
                        )}
                        <InputError message={errors.kind} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Créer le brouillon
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
