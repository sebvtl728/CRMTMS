import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/crm';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

export interface Installment {
    id: string;
    label: string;
    due_on: string;
    amount: string | null;
    percent: string | null;
    amount_label: string | null;
    invoiced: boolean;
}

type Row = {
    id: string | null;
    label: string;
    due_on: string;
    amount: string;
    percent: string;
    invoiced: boolean;
};

const toRow = (i: Installment): Row => ({
    id: i.id,
    label: i.label,
    due_on: i.due_on,
    amount: i.amount ?? '',
    percent: i.percent ?? '',
    invoiced: i.invoiced,
});

/** The schedule of a commitment « Avance – acomptes – solde » (M4): amounts or percents of the maximum amount. */
export function InstallmentsEditor({
    commitmentId,
    installments,
    canManage,
    maxAmountSet,
}: {
    commitmentId: string;
    installments: Installment[];
    canManage: boolean;
    maxAmountSet: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const form = useForm<{ installments: Row[] }>({ installments: installments.map(toRow) });
    const errors = form.errors as Record<string, string | undefined>;
    const rows = form.data.installments;
    const set = (i: number, patch: Partial<Row>) =>
        form.setData(
            'installments',
            rows.map((r, j) => (j === i ? { ...r, ...patch } : r)),
        );

    const start = () => {
        form.clearErrors();
        form.setData('installments', installments.map(toRow));
        setEditing(true);
    };
    const save = () => {
        form.transform((d) => ({
            installments: d.installments.map((r) => ({
                id: r.id ?? undefined,
                label: r.label,
                due_on: r.due_on,
                amount: r.amount || null,
                percent: r.percent || null,
            })),
        }));
        form.put(`/marches/${commitmentId}/installments`, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };

    return (
        <div className="grid gap-2 border-t pt-3">
            <div className="flex items-center justify-between gap-2">
                <h3 className="text-sm font-semibold">Échéancier</h3>
                {canManage && !editing && (
                    <Button size="sm" variant="outline" onClick={start}>
                        Modifier l’échéancier
                    </Button>
                )}
            </div>
            {!maxAmountSet && <p className="text-muted-foreground text-sm">Saisissez le montant maximum de l’engagement pour un échéancier.</p>}
            {!editing ? (
                installments.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucune échéance.</p>
                ) : (
                    <ul className="grid gap-1 text-sm">
                        {installments.map((i) => (
                            <li key={i.id} className="flex flex-wrap justify-between gap-2">
                                <span>
                                    {i.label} <span className="text-muted-foreground">· {formatDate(i.due_on)}</span>
                                    {i.percent && <span className="text-muted-foreground"> · {i.percent} %</span>}
                                </span>
                                <span className="tabular-nums">
                                    {i.amount_label ?? '—'}
                                    {i.invoiced && <span className="text-muted-foreground"> · facturée</span>}
                                </span>
                            </li>
                        ))}
                    </ul>
                )
            ) : (
                <div className="grid gap-2">
                    {rows.map((r, i) => (
                        <div key={r.id ?? `new-${i}`} className="grid grid-cols-[2fr_1fr_1fr_1fr_auto] items-center gap-2">
                            <Input aria-label="Libellé" value={r.label} onChange={(e) => set(i, { label: e.target.value })} disabled={r.invoiced} />
                            <Input
                                aria-label="Date"
                                type="date"
                                value={r.due_on}
                                onChange={(e) => set(i, { due_on: e.target.value })}
                                disabled={r.invoiced}
                            />
                            <Input
                                aria-label="Montant HT"
                                placeholder="Montant"
                                value={r.amount}
                                onChange={(e) => set(i, { amount: e.target.value, percent: '' })}
                                disabled={r.invoiced}
                            />
                            <Input
                                aria-label="Pourcentage"
                                placeholder="%"
                                value={r.percent}
                                onChange={(e) => set(i, { percent: e.target.value, amount: '' })}
                                disabled={r.invoiced}
                            />
                            <Button
                                size="sm"
                                variant="ghost"
                                aria-label="Retirer l’échéance"
                                disabled={r.invoiced}
                                onClick={() =>
                                    form.setData(
                                        'installments',
                                        rows.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        </div>
                    ))}
                    <InputError message={errors.installments ?? Object.values(errors)[0]} />
                    <div className="flex flex-wrap justify-between gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                form.setData('installments', [...rows, { id: null, label: '', due_on: '', amount: '', percent: '', invoiced: false }])
                            }
                        >
                            <Plus className="h-4 w-4" />
                            Ajouter une échéance
                        </Button>
                        <div className="flex gap-2">
                            <Button size="sm" variant="ghost" onClick={() => setEditing(false)}>
                                Annuler
                            </Button>
                            <Button size="sm" onClick={save} disabled={form.processing}>
                                Enregistrer
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
