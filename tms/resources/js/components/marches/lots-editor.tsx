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
    training_ids: string[];
}

/** The dialog creating (lot null) or editing a lot of a commitment. */
export function LotDialog({
    commitmentId,
    lot,
    open,
    onClose,
    options,
}: {
    commitmentId: string;
    lot: LotFields | null;
    open: boolean;
    onClose: () => void;
    options: { pricing_units: Option[]; training_choices: Option[] };
}) {
    const form = useForm({ id: '', number: '', title: '', places: '', unit_price: '', pricing_unit_id: '', hours: '', training_ids: [] as string[] });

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
            training_ids: lot?.training_ids ?? [],
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, lot]);

    const toggle = (id: string) =>
        form.setData(
            'training_ids',
            form.data.training_ids.includes(id) ? form.data.training_ids.filter((t) => t !== id) : [...form.data.training_ids, id],
        );
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, id: d.id || undefined }));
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
