import { Choice, Field, type Option } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';

export interface LotFields {
    id: string;
    number: string;
    title: string;
    places: number | null;
    unit_price: string | null;
    pricing_unit_id: string | null;
    hours: string | null;
    /** « session » lots: sessions planned and cancellation fee rate (%). */
    sessions_planned?: number | null;
    cancellation_rate?: string | null;
    training_ids: string[];
    region_agora: boolean;
    region_contract_number: string | null;
    region_general_objective_id: string | null;
    region_remuneration_open: boolean;
}

/** The dialog creating (lot null) or editing a lot of a commitment. */
export function LotDialog({
    commitmentId,
    lot,
    open,
    onClose,
    options,
    regionExport = false,
}: {
    commitmentId: string;
    lot: LotFields | null;
    open: boolean;
    onClose: () => void;
    options: { pricing_units: Option[]; training_choices: Option[]; region_objectives?: Option[]; session_units?: string[] };
    /** The commitment is exported to the Région platform: the Région fields of the lot are shown. */
    regionExport?: boolean;
}) {
    const form = useForm({
        id: '',
        number: '',
        title: '',
        places: '',
        unit_price: '',
        pricing_unit_id: '',
        hours: '',
        sessions: '',
        cancellation_rate: '',
        training_ids: [] as string[],
        region_agora: true as boolean,
        region_contract_number: '',
        region_general_objective_id: '',
        region_remuneration_open: false as boolean,
    });

    useEffect(() => {
        if (!open) return;
        form.clearErrors();
        form.setData({
            id: lot?.id ?? '',
            number: lot?.number ?? '',
            title: lot?.title ?? '',
            places: lot?.places === null || lot?.places === undefined ? '' : String(lot.places),
            unit_price: lot?.unit_price ?? '',
            pricing_unit_id: lot?.pricing_unit_id ?? '',
            hours: lot?.hours ?? '',
            sessions: lot?.sessions_planned === null || lot?.sessions_planned === undefined ? '' : String(lot.sessions_planned),
            cancellation_rate: lot?.cancellation_rate ?? '',
            training_ids: lot?.training_ids ?? [],
            region_agora: lot?.region_agora ?? true,
            region_contract_number: lot?.region_contract_number ?? '',
            region_general_objective_id: lot?.region_general_objective_id ?? '',
            region_remuneration_open: lot?.region_remuneration_open ?? false,
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, lot]);

    // A « session » lot (meta.unit session): billed per session, with a cancellation fee.
    const sessionUnit = (options.session_units ?? []).includes(form.data.pricing_unit_id);
    const toggle = (id: string) =>
        form.setData(
            'training_ids',
            form.data.training_ids.includes(id) ? form.data.training_ids.filter((t) => t !== id) : [...form.data.training_ids, id],
        );
    const submit = (e: FormEvent) => {
        e.preventDefault();
        // The Région fields are sent only when shown: a lot of a commitment not exported keeps its values.
        form.transform(({ region_agora, region_contract_number, region_general_objective_id, region_remuneration_open, ...d }) => ({
            ...d,
            id: d.id || undefined,
            sessions: sessionUnit ? d.sessions : '',
            cancellation_rate: sessionUnit ? d.cancellation_rate : '',
            ...(regionExport
                ? {
                      region_agora,
                      region_contract_number: region_contract_number || null,
                      region_general_objective_id: region_general_objective_id || null,
                      region_remuneration_open,
                  }
                : {}),
        }));
        form.post(`/marches/${commitmentId}/lots`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{lot ? `Lot ${lot.number}` : 'Nouveau lot'}</DialogTitle>
                    <DialogDescription>Sans formation cochée, le lot couvre toute formation. Sans places, il n’a pas de plafond.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <div className="grid gap-3">
                        <div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
                            <Field
                                id="lot-number"
                                label="N°"
                                value={form.data.number}
                                maxLength={20}
                                onChange={(v) => form.setData('number', v)}
                                error={form.errors.number}
                            />
                            <Field
                                id="lot-title"
                                label="Intitulé"
                                value={form.data.title}
                                maxLength={200}
                                onChange={(v) => form.setData('title', v)}
                                error={form.errors.title}
                            />
                        </div>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <Field
                                id="lot-places"
                                label="Places achetées"
                                type="number"
                                value={form.data.places}
                                onChange={(v) => form.setData('places', v)}
                                error={form.errors.places}
                            />
                            <Field
                                id="lot-price"
                                label="Prix unitaire HT (€)"
                                value={form.data.unit_price}
                                onChange={(v) => form.setData('unit_price', v)}
                                error={form.errors.unit_price}
                            />
                            <Field
                                id="lot-hours"
                                label="Heures achetées"
                                value={form.data.hours}
                                onChange={(v) => form.setData('hours', v)}
                                error={form.errors.hours}
                            />
                        </div>
                        <Choice
                            id="lot-unit"
                            label="Unité de prix"
                            value={form.data.pricing_unit_id}
                            options={options.pricing_units}
                            none="Non précisée"
                            onChange={(v) => form.setData('pricing_unit_id', v)}
                            error={form.errors.pricing_unit_id}
                        />
                        {sessionUnit && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field
                                    id="lot-sessions"
                                    label="Sessions prévues"
                                    type="number"
                                    value={form.data.sessions}
                                    onChange={(v) => form.setData('sessions', v)}
                                    error={form.errors.sessions}
                                />
                                <Field
                                    id="lot-cancellation-rate"
                                    label="Indemnité d'annulation (%)"
                                    value={form.data.cancellation_rate}
                                    onChange={(v) => form.setData('cancellation_rate', v)}
                                    error={form.errors.cancellation_rate}
                                />
                            </div>
                        )}
                        <fieldset className="grid gap-1">
                            <legend className="text-sm font-medium">Formations couvertes</legend>
                            <div className="max-h-48 overflow-y-auto rounded-md border p-2">
                                {options.training_choices.map((t) => (
                                    <label key={t.value} className="flex items-center gap-2 py-1 text-sm">
                                        <Checkbox checked={form.data.training_ids.includes(t.value)} onCheckedChange={() => toggle(t.value)} />
                                        {t.label}
                                    </label>
                                ))}
                            </div>
                            {form.errors.training_ids && <p className="text-destructive text-sm">{form.errors.training_ids}</p>}
                        </fieldset>
                        {regionExport && (
                            <fieldset className="grid gap-3">
                                <legend className="text-sm font-medium">Export plateforme Région</legend>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={form.data.region_agora} onCheckedChange={(c) => form.setData('region_agora', c === true)} />
                                    Action interfacée AGORA
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.region_remuneration_open}
                                        onCheckedChange={(c) => form.setData('region_remuneration_open', c === true)}
                                    />
                                    Action ouverte à rémunération
                                </label>
                                <Field
                                    id="lot-region-contract"
                                    label="N° de convention Région (si différent)"
                                    value={form.data.region_contract_number}
                                    maxLength={50}
                                    onChange={(v) => form.setData('region_contract_number', v)}
                                    error={form.errors.region_contract_number}
                                />
                                <Choice
                                    id="lot-region-objective"
                                    label="Objectif général par défaut"
                                    value={form.data.region_general_objective_id}
                                    options={options.region_objectives ?? []}
                                    none="Aucun"
                                    onChange={(v) => form.setData('region_general_objective_id', v)}
                                    error={form.errors.region_general_objective_id}
                                />
                            </fieldset>
                        )}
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

interface SessionHit {
    id: string;
    label: string;
    starts_on: string;
    ends_on: string;
    /** The lot (of this or another commitment) the session is already filed under. */
    linked_lot: string | null;
}

/** Searches the sessions a lot covers and files one under it. */
export function AttachSession({
    commitmentId,
    lotId,
    exclude = [],
    trainingIds = [],
    onDone,
}: {
    commitmentId: string;
    lotId: string;
    exclude?: string[];
    /** The trainings the lot covers: the first one preselected by « Nouvelle session ». */
    trainingIds?: string[];
    onDone?: () => void;
}) {
    const [q, setQ] = useState('');
    const [hits, setHits] = useState<SessionHit[]>([]);
    const form = useForm({ session_id: '' });

    useEffect(() => {
        const timer = setTimeout(() => {
            fetch(`/marches/${commitmentId}/lots/${lotId}/sessions/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : []))
                .then(setHits)
                .catch(() => setHits([]));
        }, 250);
        return () => clearTimeout(timer);
    }, [q, commitmentId, lotId]);

    const attach = (id: string) => {
        form.transform(() => ({ session_id: id }));
        form.post(`/marches/${commitmentId}/lots/${lotId}/sessions`, { preserveScroll: true, onSuccess: () => onDone?.() });
    };

    return (
        <div className="grid gap-2">
            <Label htmlFor={`search-${lotId}`}>Chercher une session</Label>
            <Input id={`search-${lotId}`} placeholder="Intitulé, numéro ou formation" value={q} onChange={(e) => setQ(e.target.value)} />
            {form.errors.session_id && <p className="text-destructive text-sm">{form.errors.session_id}</p>}
            <ul className="grid">
                {hits
                    .filter((s) => !exclude.includes(s.id))
                    .slice(0, 8)
                    .map((s) => (
                        <li key={s.id} className="flex items-center justify-between gap-2 border-t py-2 text-sm">
                            <span className="min-w-0">
                                <span className={s.linked_lot ? 'text-muted-foreground' : undefined}>{s.label}</span>
                                {s.linked_lot && <span className="text-muted-foreground block text-xs">Déjà rattachée : {s.linked_lot}</span>}
                            </span>
                            <Button size="sm" variant="outline" onClick={() => attach(s.id)} disabled={form.processing || s.linked_lot !== null}>
                                Rattacher
                            </Button>
                        </li>
                    ))}
            </ul>
            {hits.filter((s) => !exclude.includes(s.id)).length === 0 && (
                <p className="text-muted-foreground text-sm">
                    {q.trim() === '' ? 'Tapez pour chercher.' : 'Aucune session couverte par ce lot ne correspond.'}
                </p>
            )}
            <p className="text-muted-foreground border-t pt-3 text-sm">
                La session n’existe pas encore ?{' '}
                <Link
                    href={trainingIds[0] ? `/sessions/create?training=${trainingIds[0]}` : '/sessions/create'}
                    className="text-primary font-medium underline-offset-4 hover:underline"
                >
                    Nouvelle session
                </Link>
                , puis rattachez-la depuis la carte « Marché public » de sa page.
            </p>
        </div>
    );
}
