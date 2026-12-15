import { Choice, Field, type Option } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/crm';
import { Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';

/** French labels of places, hours and amount (null: not applicable). */
export interface QuantityLabels {
    places: string | null;
    hours: string | null;
    amount: string | null;
}

export interface Order {
    id: string;
    number: string;
    ordered_on: string;
    session_id: string | null;
    session_label: string | null;
    places: number | null;
    hours: string | null;
    amount: string | null;
    starts_on: string | null;
    ends_on: string | null;
    notes: string | null;
    ordered_label: QuantityLabels;
    consumed_label: QuantityLabels;
    /** Orders of a « session » lot: sessions ordered and the sessions covered. */
    sessions?: number | null;
    session_ids?: string[];
    sessions_list?: { id: string; label: string | null }[];
    sessions_label?: string | null;
    /** The funder invoiced in place of the buyer (null: the buyer). */
    bill_to_organisation_id?: string | null;
    bill_to_label?: string | null;
}

export interface LotConsumption {
    total_label: QuantityLabels;
    planned_label: QuantityLabels;
    under_orders_label: QuantityLabels;
    ordered_label: QuantityLabels;
    without_order: { session_id: string; label: string | null; trainees: number }[];
    /** « session » lots: « 3 sessions réalisées sur 11 commandées · … ». */
    sessions_label?: string | null;
}

const dash = (v: string | null) => v ?? '—';

/** « 2 / 10 » : consumed against ordered. */
function Pair({ consumed, ordered }: { consumed: string | null; ordered: string | null }) {
    return (
        <span>
            {dash(consumed)}
            <span className="text-muted-foreground"> / {dash(ordered)}</span>
        </span>
    );
}

/** The orders of a lot, with what each orders and consumes, and the totals of the lot. */
export function LotOrders({
    commitmentId,
    lotId,
    orders,
    consumption,
    canManage,
    onEdit,
    onDelete,
}: {
    commitmentId: string;
    lotId: string;
    orders: Order[];
    consumption: LotConsumption;
    canManage: boolean;
    onEdit: (order: Order | null) => void;
    onDelete: (url: string, question: string) => void;
}) {
    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <h4 className="text-sm font-semibold">
                    Bons de commande <span className="text-muted-foreground font-normal">({orders.length})</span>
                </h4>
                {canManage && (
                    <Button size="sm" variant="outline" onClick={() => onEdit(null)}>
                        <Plus className="h-4 w-4" />
                        Ajouter un bon
                    </Button>
                )}
            </div>
            {orders.length > 0 && <p className="text-muted-foreground text-xs">Chaque colonne : consommé / commandé.</p>}
            {orders.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucun bon de commande.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="py-2 pr-3 font-semibold">N°</th>
                                <th className="py-2 pr-3 font-semibold">Session</th>
                                <th className="py-2 pr-3 font-semibold">Places</th>
                                <th className="py-2 pr-3 font-semibold">Heures</th>
                                <th className="py-2 pr-3 font-semibold">Montant HT</th>
                                {canManage && <th className="sr-only">Actions</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {orders.map((o) => (
                                <tr key={o.id} className="border-t align-top">
                                    <td className="py-2 pr-3 whitespace-nowrap">
                                        {o.number}
                                        <div className="text-muted-foreground text-xs">
                                            du {formatDate(o.ordered_on)}
                                            {o.ends_on && ` · jusqu’au ${formatDate(o.ends_on)}`}
                                        </div>
                                    </td>
                                    <td className="py-2 pr-3">
                                        {o.session_id ? (
                                            <Link href={`/sessions/${o.session_id}`} className="text-primary hover:underline">
                                                {o.session_label ?? 'Session'}
                                            </Link>
                                        ) : o.sessions_list && o.sessions_list.length > 0 ? (
                                            <ul className="grid gap-0.5">
                                                {o.sessions_list.map((s) => (
                                                    <li key={s.id}>
                                                        <Link href={`/sessions/${s.id}`} className="text-primary hover:underline">
                                                            {s.label ?? 'Session'}
                                                        </Link>
                                                    </li>
                                                ))}
                                            </ul>
                                        ) : (
                                            <span className="text-muted-foreground">À préciser</span>
                                        )}
                                        {o.sessions_label && <div className="text-muted-foreground text-xs">{o.sessions_label}</div>}
                                        {o.bill_to_label && <div className="text-muted-foreground text-xs">Facturé à {o.bill_to_label}</div>}
                                    </td>
                                    <td className="py-2 pr-3">
                                        <Pair consumed={o.consumed_label.places} ordered={o.ordered_label.places} />
                                    </td>
                                    <td className="py-2 pr-3">
                                        <Pair consumed={o.consumed_label.hours} ordered={o.ordered_label.hours} />
                                    </td>
                                    <td className="py-2 pr-3">
                                        <Pair consumed={o.consumed_label.amount} ordered={o.ordered_label.amount} />
                                    </td>
                                    {canManage && (
                                        <td className="py-2 text-right whitespace-nowrap">
                                            <Button size="sm" variant="ghost" onClick={() => onEdit(o)} aria-label={`Modifier ${o.number}`}>
                                                <Pencil className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    onDelete(`/marches/${commitmentId}/orders/${o.id}`, `Supprimer le bon de commande ${o.number} ?`)
                                                }
                                                aria-label={`Supprimer ${o.number}`}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                        {orders.length > 1 && (
                            <tfoot>
                                <tr className="border-t font-semibold">
                                    <td className="py-2 pr-3" colSpan={2}>
                                        Total des bons
                                    </td>
                                    <td className="py-2 pr-3">
                                        <Pair consumed={consumption.under_orders_label.places} ordered={consumption.ordered_label.places} />
                                    </td>
                                    <td className="py-2 pr-3">
                                        <Pair consumed={consumption.under_orders_label.hours} ordered={consumption.ordered_label.hours} />
                                    </td>
                                    <td className="py-2 pr-3">
                                        <Pair consumed={consumption.under_orders_label.amount} ordered={consumption.ordered_label.amount} />
                                    </td>
                                    {canManage && <td />}
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            )}
            {consumption.without_order.length > 0 && (
                <ul className="text-destructive grid gap-1 text-sm" data-lot={lotId}>
                    {consumption.without_order.map((s) => (
                        <li key={s.session_id}>
                            Sans bon de commande : {s.label ?? 'session'} ({s.trainees} stagiaire{s.trainees > 1 ? 's' : ''} financé
                            {s.trainees > 1 ? 's' : ''})
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

interface SessionHit {
    id: string;
    label: string;
    starts_on?: string;
    ends_on?: string;
    capacity?: number | null;
    planned_hours?: string | null;
}

/** « 6 300,50 » or « 6300.50 » → 630050 cents; null when not a number. */
function cents(value: string): number | null {
    const v = value.replace(/[\s\u00A0\u202F]/g, '').replace(',', '.');
    if (v === '' || !/^\d+(\.\d{1,2})?$/.test(v)) return null;
    return Math.round(Number(v) * 100);
}

const quantity = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
const money = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/**
 * What a session gives a new order: places = its capacity, hours =
 * capacity × its planned hours, amount from the lot (hour → hours × price,
 * place → places × price), its dates. Fields it cannot tell stay as typed.
 */
function prefill(session: SessionHit, unit: string | null, unitPrice: string | null) {
    const places = session.capacity ?? null;
    // Hundredths of hours, integer arithmetic.
    const planned = session.planned_hours ? Math.round(Number(session.planned_hours) * 100) : null;
    const hundredths = places !== null && planned !== null ? places * planned : null;
    const price = unitPrice ? cents(unitPrice) : null;
    let amount: number | null = null;
    if (price !== null && unit === 'hour' && hundredths !== null) amount = Math.round((hundredths * price) / 100);
    if (price !== null && unit === 'place' && places !== null) amount = places * price;

    return {
        places: places === null ? null : String(places),
        hours: hundredths === null ? null : quantity.format(hundredths / 100),
        amount: amount === null ? null : money.format(amount / 100),
        starts_on: session.starts_on ?? null,
        ends_on: session.ends_on ?? null,
    };
}

/** The dialog creating (order null) or editing an order of a lot. */
export function OrderDialog({
    commitmentId,
    lotId,
    order,
    open,
    onClose,
    sessions,
    unit = null,
    unitPrice = null,
    remainingCents = null,
    billTo = [],
}: {
    commitmentId: string;
    lotId: string | null;
    order: Order | null;
    open: boolean;
    onClose: () => void;
    sessions: SessionHit[];
    /** meta.unit of the pricing unit of the lot (hour, place, flat). */
    unit?: string | null;
    /** Unit price of the lot, French (« 15,00 »). */
    unitPrice?: string | null;
    /** What remains of the maximum of the commitment for this order (null: no maximum). */
    remainingCents?: number | null;
    /** The funders the order may be invoiced to instead of the buyer. */
    billTo?: Option[];
}) {
    // A « session » lot: the order covers several sessions and the number of sessions ordered.
    const multi = unit === 'session';
    const form = useForm({
        id: '',
        lot_id: '',
        number: '',
        ordered_on: '',
        session_id: '',
        session_ids: [] as string[],
        sessions: '',
        bill_to_organisation_id: '',
        places: '',
        hours: '',
        amount: '',
        starts_on: '',
        ends_on: '',
        notes: '',
    });
    const [q, setQ] = useState('');
    const [hits, setHits] = useState<SessionHit[]>([]);

    useEffect(() => {
        if (!open) return;
        form.clearErrors();
        setQ('');
        setHits([]);
        // A new order of a lot with a single session: that session, its figures prefilled.
        const only = !order && sessions.length === 1 ? sessions[0] : null;
        const filled = only ? prefill(only, unit, unitPrice) : null;
        form.setData({
            id: order?.id ?? '',
            lot_id: lotId ?? '',
            number: order?.number ?? '',
            ordered_on: order?.ordered_on ?? '',
            session_id: multi ? '' : (order?.session_id ?? only?.id ?? ''),
            session_ids: order?.session_ids ?? [],
            sessions: order?.sessions === null || order?.sessions === undefined ? '' : String(order.sessions),
            bill_to_organisation_id: order?.bill_to_organisation_id ?? '',
            places: order?.places === null || order?.places === undefined ? (filled?.places ?? '') : String(order.places),
            hours: order?.hours ?? filled?.hours ?? '',
            amount: order?.amount ?? filled?.amount ?? '',
            starts_on: order?.starts_on ?? filled?.starts_on ?? '',
            ends_on: order?.ends_on ?? filled?.ends_on ?? '',
            notes: order?.notes ?? '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, order, lotId]);

    useEffect(() => {
        if (!open || !lotId || q.trim() === '') return;
        const timer = setTimeout(() => {
            fetch(`/marches/${commitmentId}/lots/${lotId}/sessions/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : []))
                .then(setHits)
                .catch(() => setHits([]));
        }, 250);
        return () => clearTimeout(timer);
    }, [q, open, commitmentId, lotId]);

    const choices: Option[] = useMemo(() => {
        const all = [...sessions, ...hits];
        if (order?.session_id && order.session_label) all.push({ id: order.session_id, label: order.session_label });
        for (const s of order?.sessions_list ?? []) all.push({ id: s.id, label: s.label ?? 'Session' });
        const seen = new Set<string>();
        return all.filter((s) => !seen.has(s.id) && seen.add(s.id)).map((s) => ({ value: s.id, label: s.label }));
    }, [sessions, hits, order]);

    const labelOf = (id: string) => choices.find((c) => c.value === id)?.label ?? 'Session';
    const addSession = (id: string) => id && !form.data.session_ids.includes(id) && form.setData('session_ids', [...form.data.session_ids, id]);
    const removeSession = (id: string) =>
        form.setData(
            'session_ids',
            form.data.session_ids.filter((s) => s !== id),
        );

    // Choosing a session prefills its figures, all still editable.
    const pickSession = (id: string) => {
        const session = [...sessions, ...hits].find((s) => s.id === id);
        const filled = session ? prefill(session, unit, unitPrice) : null;
        form.setData((d) => ({
            ...d,
            session_id: id,
            places: filled?.places ?? d.places,
            hours: filled?.hours ?? d.hours,
            amount: filled?.amount ?? d.amount,
            starts_on: filled?.starts_on ?? d.starts_on,
            ends_on: filled?.ends_on ?? d.ends_on,
        }));
    };
    const amountCents = cents(form.data.amount);
    const beyond = remainingCents !== null && amountCents !== null && amountCents > remainingCents;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, id: d.id || undefined, bill_to_organisation_id: d.bill_to_organisation_id || null }));
        form.post(`/marches/${commitmentId}/orders`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{order ? `Bon de commande ${order.number}` : 'Nouveau bon de commande'}</DialogTitle>
                    <DialogDescription>
                        {multi
                            ? 'Un bon de commande de ce lot couvre plusieurs sessions ; les ajouter les range sous ce lot.'
                            : 'Un bon de commande vise une session ; la choisir la range sous ce lot. Elle peut se préciser plus tard.'}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <div className="grid gap-3">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field
                                id="order-number"
                                label="N° du bon de commande"
                                value={form.data.number}
                                maxLength={50}
                                onChange={(v) => form.setData('number', v)}
                                error={form.errors.number}
                            />
                            <Field
                                id="order-date"
                                label="Date"
                                type="date"
                                value={form.data.ordered_on}
                                onChange={(v) => form.setData('ordered_on', v)}
                                error={form.errors.ordered_on}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="order-session-search">Chercher une session</Label>
                            <Input
                                id="order-session-search"
                                placeholder="Intitulé, numéro ou formation"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()}
                            />
                        </div>
                        {multi ? (
                            <>
                                <Choice
                                    id="order-session-add"
                                    label="Ajouter une session"
                                    value=""
                                    options={choices.filter((c) => !form.data.session_ids.includes(c.value))}
                                    none="Choisir une session"
                                    onChange={addSession}
                                    error={form.errors.session_ids}
                                />
                                {form.data.session_ids.length > 0 && (
                                    <ul className="grid gap-1 text-sm">
                                        {form.data.session_ids.map((id) => (
                                            <li key={id} className="flex items-center justify-between gap-2 rounded-md border px-2 py-1">
                                                <span>{labelOf(id)}</span>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => removeSession(id)}
                                                    aria-label={`Retirer ${labelOf(id)}`}
                                                >
                                                    Retirer
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <Field
                                    id="order-sessions"
                                    label="Sessions commandées"
                                    type="number"
                                    value={form.data.sessions}
                                    onChange={(v) => form.setData('sessions', v)}
                                    error={form.errors.sessions}
                                />
                            </>
                        ) : (
                            <Choice
                                id="order-session"
                                label="Session"
                                value={form.data.session_id}
                                options={choices}
                                none="À préciser"
                                onChange={pickSession}
                                error={form.errors.session_id}
                            />
                        )}
                        <Choice
                            id="order-bill-to"
                            label="Facturé à"
                            value={form.data.bill_to_organisation_id}
                            options={billTo}
                            none="L'acheteur du marché"
                            onChange={(v) => form.setData('bill_to_organisation_id', v)}
                            error={form.errors.bill_to_organisation_id}
                        />
                        <div className={multi ? 'hidden' : 'grid gap-3 sm:grid-cols-3'}>
                            <Field
                                id="order-places"
                                label="Places commandées"
                                type="number"
                                value={form.data.places}
                                onChange={(v) => form.setData('places', v)}
                                error={form.errors.places}
                            />
                            <Field
                                id="order-hours"
                                label="Heures commandées"
                                value={form.data.hours}
                                onChange={(v) => form.setData('hours', v)}
                                error={form.errors.hours}
                            />
                            <Field
                                id="order-amount"
                                label="Montant HT (€)"
                                value={form.data.amount}
                                onChange={(v) => form.setData('amount', v)}
                                error={form.errors.amount}
                            />
                        </div>
                        {beyond && (
                            <p className="flex items-start gap-2 text-sm text-amber-600" role="status">
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                Ce montant dépasse ce qui reste du montant maximum de l’engagement (
                                {money.format(Math.max(remainingCents ?? 0, 0) / 100)} €). Vous pouvez l’enregistrer quand même.
                            </p>
                        )}
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field
                                id="order-starts"
                                label="Début"
                                type="date"
                                value={form.data.starts_on}
                                onChange={(v) => form.setData('starts_on', v)}
                                error={form.errors.starts_on}
                            />
                            <Field
                                id="order-ends"
                                label="Fin"
                                type="date"
                                value={form.data.ends_on}
                                onChange={(v) => form.setData('ends_on', v)}
                                error={form.errors.ends_on}
                            />
                        </div>
                        <Field
                            id="order-notes"
                            label="Notes"
                            value={form.data.notes}
                            onChange={(v) => form.setData('notes', v)}
                            error={form.errors.notes}
                        />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
