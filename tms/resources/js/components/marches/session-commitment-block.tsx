import { type QuantityLabels } from '@/components/marches/orders';
import { PlacesBadge, type PlaceCounts } from '@/components/marches/places-badge';
import { Choice, Field } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CircleCheck, HandCoins } from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface FundingPlan {
    trainees: number;
    amount: string | null;
    needs_amount: boolean;
    out_of_reach: number;
    types: { id: string; label: string }[];
    funding_type_id: string | null;
}

interface Linked {
    lot_id: string;
    commitment_id: string;
    commitment_title: string;
    label: string | null;
    counts: PlaceCounts;
    unfunded: number;
    /** Trainees of the session holding a place, and those a funding linked to the lot covers. */
    funding_state: { held: number; funded: number };
    can_open: boolean;
    can_detach: boolean;
    /** The commitment is exported to the Région platform, and the Région action number of the session. */
    region_export: boolean;
    region_action_number: string | null;
    order: { number: string; bill_to?: string | null; sessions_label?: string | null; ordered: QuantityLabels; consumed: QuantityLabels } | null;
    /** A session of a « session » lot: « Forfait dû : … » or « Indemnité due : … ». */
    session_due?: { state: string; label: string } | null;
    funding_plan: FundingPlan | null;
}

interface Choice {
    lot_id: string;
    commitment_id: string;
    label: string;
}

/** « Marché public » on a session: its lot and places, or the lots it may be filed under. */
export function SessionCommitmentBlock({
    session_id,
    linked,
    choices,
    can_manage,
}: {
    session_id: string;
    linked: Linked | null;
    choices: Choice[];
    can_manage: boolean;
}) {
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [funding, setFunding] = useState(false);
    const options = { preserveScroll: true, onError: (e: Record<string, string>) => setError(Object.values(e)[0] ?? null) };

    if (linked) {
        return (
            <div className="grid gap-1 text-sm">
                <div className="flex flex-wrap items-center gap-3">
                    {linked.can_open ? (
                        <Link href={`/marches/${linked.commitment_id}`} className="text-primary hover:underline">
                            {linked.label}
                        </Link>
                    ) : (
                        <span>{linked.commitment_title}</span>
                    )}
                    <PlacesBadge counts={linked.counts} />
                    {linked.funding_plan && linked.funding_plan.trainees > 0 && (
                        <Button size="sm" variant="outline" onClick={() => setFunding(true)}>
                            <HandCoins className="h-4 w-4" />
                            Financer les stagiaires par ce marché
                        </Button>
                    )}
                    {linked.can_detach && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => router.delete(`/marches/${linked.commitment_id}/sessions/${session_id}`, options)}
                        >
                            Détacher
                        </Button>
                    )}
                </div>
                {linked.order &&
                    (linked.order.sessions_label ? (
                        <p>
                            Bon de commande {linked.order.number} : {linked.order.sessions_label}
                            {linked.order.bill_to && ` · Facturé à ${linked.order.bill_to}`}
                        </p>
                    ) : (
                        <p>
                            Bon de commande {linked.order.number} : {linked.order.consumed.places ?? '—'} / {linked.order.ordered.places ?? '—'}{' '}
                            places · {linked.order.consumed.hours ?? '—'} / {linked.order.ordered.hours ?? '—'} ·{' '}
                            {linked.order.consumed.amount ?? '—'} / {linked.order.ordered.amount ?? '—'}
                            {linked.order.bill_to && ` · Facturé à ${linked.order.bill_to}`}
                        </p>
                    ))}
                {linked.session_due && <p className="font-medium">{linked.session_due.label}</p>}
                <FundingState state={linked.funding_state} />
                {linked.region_export && (
                    <RegionActionNumber
                        url={`/marches/${linked.commitment_id}/sessions/${session_id}/region-action`}
                        value={linked.region_action_number}
                        editable={linked.can_detach}
                    />
                )}
                {linked.funding_plan && linked.funding_plan.out_of_reach > 0 && (
                    <p className="text-muted-foreground">
                        {linked.funding_plan.out_of_reach} stagiaire{linked.funding_plan.out_of_reach > 1 ? 's' : ''} sans financement du marché dans
                        des dossiers hors de votre périmètre.
                    </p>
                )}
                {error && <p className="text-destructive">{error}</p>}
                {linked.funding_plan && (
                    <FundTraineesDialog
                        open={funding}
                        onClose={() => setFunding(false)}
                        url={`/marches/${linked.commitment_id}/lots/${linked.lot_id}/sessions/${session_id}/fund`}
                        plan={linked.funding_plan}
                    />
                )}
            </div>
        );
    }

    const choice = choices.find((c) => c.lot_id === value);
    return can_manage ? (
        <div className="grid gap-1 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <select
                    aria-label="Lot du marché"
                    className="border-input bg-background rounded-md border px-2 py-1 text-sm"
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                >
                    <option value="">Choisir un lot</option>
                    {choices.map((c) => (
                        <option key={c.lot_id} value={c.lot_id}>
                            {c.label}
                        </option>
                    ))}
                </select>
                {choice && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`/marches/${choice.commitment_id}/lots/${choice.lot_id}/sessions`, { session_id }, options)}
                    >
                        Rattacher
                    </Button>
                )}
            </div>
            {error && <p className="text-destructive">{error}</p>}
        </div>
    ) : null;
}

/** « 2/2 stagiaires financés par le marché ✓ », « 1/3 … » with a warning, or no trainee yet: always shown. */
function FundingState({ state }: { state: { held: number; funded: number } }) {
    if (state.held === 0) {
        return <p className="text-muted-foreground">Aucun stagiaire inscrit pour l’instant.</p>;
    }
    const text = `${state.funded}/${state.held} stagiaire${state.held > 1 ? 's' : ''} financé${state.held > 1 ? 's' : ''} par le marché`;
    return state.funded >= state.held ? (
        <p className="inline-flex items-center gap-1">
            <CircleCheck className="text-primary h-4 w-4" aria-hidden />
            {text}
        </p>
    ) : (
        <p className="text-destructive inline-flex items-center gap-1">
            <AlertTriangle className="h-4 w-4" aria-hidden />
            {text}
        </p>
    );
}

/** Confirms the fundings « Financer les stagiaires par ce marché » creates: how many trainees, for what amount. */
function FundTraineesDialog({ open, onClose, url, plan }: { open: boolean; onClose: () => void; url: string; plan: FundingPlan }) {
    const form = useForm({ funding_type_id: plan.funding_type_id ?? '', agreement_number: '', amount: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const who = `${plan.trainees} stagiaire${plan.trainees > 1 ? 's' : ''}`;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Financer les stagiaires par ce marché</DialogTitle>
                    <DialogDescription>
                        {plan.needs_amount
                            ? `${who} recevront un financement accordé de l’acheteur, rattaché au lot. Le lot ne donne pas de prix à l’heure ou à la place : indiquez le montant de chaque financement.`
                            : `${who} recevront un financement accordé de l’acheteur, rattaché au lot, pour ${plan.amount} HT au total (prix du lot).`}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <Choice
                        id="fund-type"
                        label="Type de financement *"
                        value={form.data.funding_type_id}
                        options={plan.types.map((t) => ({ value: t.id, label: t.label }))}
                        onChange={(v) => form.setData('funding_type_id', v)}
                        error={errors.funding_type_id}
                    />
                    <Field
                        id="fund-agreement"
                        label="N° de convention"
                        value={form.data.agreement_number}
                        maxLength={100}
                        onChange={(v) => form.setData('agreement_number', v)}
                        error={errors.agreement_number}
                    />
                    {plan.needs_amount && (
                        <Field
                            id="fund-amount"
                            label="Montant HT de chaque financement (€) *"
                            value={form.data.amount}
                            onChange={(v) => form.setData('amount', v)}
                            error={errors.amount}
                        />
                    )}
                    {errors.session_id && <p className="text-destructive text-sm">{errors.session_id}</p>}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Financer {who}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** « N° d'action Région » of a session filed under a lot of a commitment exported to the Région platform. */
function RegionActionNumber({ url, value, editable }: { url: string; value: string | null; editable: boolean }) {
    const form = useForm({ region_action_number: value ?? '' });
    if (!editable) {
        return <p>N° d’action Région : {value ?? '—'}</p>;
    }
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(url, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
            <Field
                id="region-action-number"
                label="N° d’action Région"
                value={form.data.region_action_number}
                maxLength={50}
                onChange={(v) => form.setData('region_action_number', v)}
                error={form.errors.region_action_number}
            />
            <Button type="submit" size="sm" variant="outline" disabled={form.processing}>
                Enregistrer
            </Button>
        </form>
    );
}
