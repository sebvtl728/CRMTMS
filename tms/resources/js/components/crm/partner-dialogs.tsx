import InputError from '@/components/input-error';
import { FichePicker, type Picked } from '@/components/sessions/fiche-picker';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { todayIso } from '@/lib/crm';
import {
    centsField,
    DIRECTIONS,
    type OfferRow,
    type Option,
    type PartnerOption,
    previewMargin,
    rateField,
    type SaleRow,
    type ShareMode,
} from '@/lib/partners';
import { formatCents, formatRate } from '@/lib/revenue';
import { router, useForm } from '@inertiajs/react';
import { FormEventHandler, ReactNode, useEffect, useState } from 'react';

const SELECT = 'border-input bg-background focus:ring-ring h-9 w-full rounded-md border px-3 text-sm focus:ring-2 focus:outline-hidden';
const CLIENTS_URL = '/crm/partners/clients';

function Field({ id, label, error, children, hint }: { id: string; label: string; error?: string; children: ReactNode; hint?: string }) {
    return (
        <div className="grid gap-1">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function ShareFields({
    prefix,
    mode,
    amount,
    rate,
    errors,
    onMode,
    onAmount,
    onRate,
}: {
    prefix: string;
    mode: ShareMode;
    amount: string;
    rate: string;
    errors: Record<string, string | undefined>;
    onMode: (m: ShareMode) => void;
    onAmount: (v: string) => void;
    onRate: (v: string) => void;
}) {
    return (
        <div className="grid gap-2 sm:grid-cols-2">
            <Field id={`${prefix}-share-mode`} label="Part du partenaire en">
                <select id={`${prefix}-share-mode`} className={SELECT} value={mode} onChange={(e) => onMode(e.target.value as ShareMode)}>
                    <option value="percent">Pourcentage du prix</option>
                    <option value="amount">Montant par unité</option>
                </select>
            </Field>
            {mode === 'percent' ? (
                <Field id={`${prefix}-share-rate`} label="Pourcentage (%)" error={errors.share_rate}>
                    <Input id={`${prefix}-share-rate`} inputMode="decimal" value={rate} onChange={(e) => onRate(e.target.value)} placeholder="25" />
                </Field>
            ) : (
                <Field id={`${prefix}-share-amount`} label="Montant HT par unité (€)" error={errors.share_amount}>
                    <Input
                        id={`${prefix}-share-amount`}
                        inputMode="decimal"
                        value={amount}
                        onChange={(e) => onAmount(e.target.value)}
                        placeholder="900,00"
                    />
                </Field>
            )}
        </div>
    );
}

/** A partner offer: name, price per unit, the partner's share. */
export function PartnerOfferDialog({
    open,
    offer,
    partners,
    units,
    das,
    onClose,
}: {
    open: boolean;
    offer: OfferRow | null;
    partners: PartnerOption[];
    units: Option[];
    das: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        organisation_id: '',
        direction: 'subcontracting',
        invoiced_by: 'us',
        label: '',
        das_id: '',
        unit_id: '',
        unit_price: '',
        share_mode: 'percent' as ShareMode,
        share_amount: '',
        share_rate: '',
        notes: '',
    });
    const { data, setData, errors, processing } = form;

    useEffect(() => {
        if (!open) return;
        form.clearErrors();
        form.setData({
            organisation_id: offer?.organisation_id ?? '',
            direction: offer?.direction ?? 'subcontracting',
            invoiced_by: offer?.invoiced_by ?? 'us',
            label: offer?.label ?? '',
            das_id: offer?.das_id ?? '',
            unit_id: offer?.unit_id ?? units[0]?.id ?? '',
            unit_price: centsField(offer?.unit_price_cents),
            share_mode: offer?.share_mode ?? 'percent',
            share_amount: centsField(offer?.share_amount_cents),
            share_rate: rateField(offer?.share_rate_bp),
            notes: offer?.notes ?? '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, offer]);

    const pickPartner = (id: string) => {
        const kinds = partners.find((p) => p.id === id)?.kinds ?? [];
        setData((d) => ({
            ...d,
            organisation_id: id,
            direction: kinds.length === 1 && kinds[0] === 'reseller' ? 'resale' : kinds.length === 1 ? 'subcontracting' : d.direction,
        }));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onClose() };
        if (offer) form.put(route('crm.partners.offers.update', offer.id), options);
        else form.post(route('crm.partners.offers.store'), options);
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{offer ? 'Modifier la formation partenaire' : 'Nouvelle formation partenaire'}</DialogTitle>
                        <DialogDescription>
                            Le prix et la part du partenaire pré-remplissent chaque mouvement ; un mouvement déjà saisi ne change pas.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        id="offer-partner"
                        label="Partenaire *"
                        error={errors.organisation_id}
                        hint={partners.length === 0 ? 'Donnez le rôle Sous-traitant ou Revendeur à une entreprise pour la proposer ici.' : undefined}
                    >
                        <select id="offer-partner" className={SELECT} value={data.organisation_id} onChange={(e) => pickPartner(e.target.value)}>
                            <option value="">Choisissez un partenaire</option>
                            {partners.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Field id="offer-direction" label="Sens" error={errors.direction}>
                            <select
                                id="offer-direction"
                                className={SELECT}
                                value={data.direction}
                                onChange={(e) => setData('direction', e.target.value)}
                            >
                                <option value="subcontracting">Sous-traitance : le partenaire réalise</option>
                                <option value="resale">Revente : le partenaire vend</option>
                            </select>
                        </Field>
                        {data.direction === 'resale' && (
                            <Field id="offer-invoiced-by" label="Qui facture le client ?">
                                <select
                                    id="offer-invoiced-by"
                                    className={SELECT}
                                    value={data.invoiced_by}
                                    onChange={(e) => setData('invoiced_by', e.target.value)}
                                >
                                    <option value="partner">Le revendeur</option>
                                    <option value="us">L'organisme</option>
                                </select>
                            </Field>
                        )}
                    </div>
                    <Field id="offer-label" label="Nom de la formation *" error={errors.label}>
                        <Input id="offer-label" value={data.label} maxLength={200} onChange={(e) => setData('label', e.target.value)} />
                    </Field>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Field id="offer-price" label="Prix de vente HT (€) *" error={errors.unit_price}>
                            <Input
                                id="offer-price"
                                inputMode="decimal"
                                value={data.unit_price}
                                onChange={(e) => setData('unit_price', e.target.value)}
                                placeholder="1 800,00"
                            />
                        </Field>
                        <Field id="offer-unit" label="Par" error={errors.unit_id}>
                            <select id="offer-unit" className={SELECT} value={data.unit_id} onChange={(e) => setData('unit_id', e.target.value)}>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <ShareFields
                        prefix="offer"
                        mode={data.share_mode}
                        amount={data.share_amount}
                        rate={data.share_rate}
                        errors={errors}
                        onMode={(m) => setData('share_mode', m)}
                        onAmount={(v) => setData('share_amount', v)}
                        onRate={(v) => setData('share_rate', v)}
                    />
                    <Field id="offer-das" label="DAS" error={errors.das_id}>
                        <select id="offer-das" className={SELECT} value={data.das_id} onChange={(e) => setData('das_id', e.target.value)}>
                            <option value="">Aucun</option>
                            {das.map((d) => (
                                <option key={d.id} value={d.id}>
                                    {d.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** A sale: the offer pre-fills price and share; the margin is shown while typing. */
export function PartnerSaleDialog({
    open,
    sale,
    offers,
    das,
    users,
    onClose,
}: {
    open: boolean;
    sale: SaleRow | null;
    offers: OfferRow[];
    das: Option[];
    /** Empty with a « Ses fiches » manage scope: the responsible is the user. */
    users: { value: string; label: string }[];
    onClose: () => void;
}) {
    const form = useForm({
        partner_offer_id: '',
        organisation_id: '',
        person_id: '',
        performed_on: todayIso(),
        quantity: '1',
        unit_price: '',
        share_mode: 'percent' as ShareMode,
        share_amount: '',
        share_rate: '',
        fees: '',
        invoiced_by: 'us',
        das_id: '',
        notes: '',
        responsible_user_id: '',
    });
    const { data, setData, errors, processing } = form;
    const [clientLabel, setClientLabel] = useState('');
    const client: Picked | null = data.organisation_id || data.person_id ? { id: data.organisation_id || data.person_id, label: clientLabel } : null;
    const offer = offers.find((o) => o.id === data.partner_offer_id) ?? null;
    const preview = previewMargin(
        data.quantity,
        data.unit_price,
        data.share_mode,
        data.share_mode === 'percent' ? data.share_rate : data.share_amount,
        data.fees,
    );

    useEffect(() => {
        if (!open) return;
        form.clearErrors();
        setClientLabel(sale?.client ?? '');
        form.setData({
            partner_offer_id: sale?.partner_offer_id ?? '',
            organisation_id: sale?.organisation_id ?? '',
            person_id: sale?.person_id ?? '',
            performed_on: sale?.performed_on ?? todayIso(),
            quantity: sale ? sale.quantity.replace('.', ',').replace(/,00$/, '') : '1',
            unit_price: centsField(sale?.unit_price_cents),
            share_mode: sale?.share_mode ?? 'percent',
            share_amount: centsField(sale?.share_amount_cents),
            share_rate: rateField(sale?.share_rate_bp),
            fees: centsField(sale?.fees_cents ?? null),
            invoiced_by: sale?.invoiced_by ?? 'us',
            das_id: sale?.das_id ?? '',
            notes: sale?.notes ?? '',
            responsible_user_id: sale?.responsible_user_id ?? '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, sale]);

    const pickOffer = (id: string) => {
        const o = offers.find((x) => x.id === id);
        setData((d) => ({
            ...d,
            partner_offer_id: id,
            unit_price: centsField(o?.unit_price_cents),
            share_mode: o?.share_mode ?? 'percent',
            share_amount: centsField(o?.share_amount_cents),
            share_rate: rateField(o?.share_rate_bp),
            invoiced_by: o?.invoiced_by ?? 'us',
            das_id: o?.das_id ?? '',
        }));
    };

    const pickClient = (kind: 'organisation' | 'person', p: Picked | null) => {
        setClientLabel(p?.label ?? '');
        setData((d) => ({ ...d, organisation_id: kind === 'organisation' ? (p?.id ?? '') : '', person_id: kind === 'person' ? (p?.id ?? '') : '' }));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onClose() };
        if (sale) form.put(route('crm.partners.sales.update', sale.id), options);
        else form.post(route('crm.partners.sales.store'), options);
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{sale ? 'Modifier le mouvement' : 'Nouveau mouvement'}</DialogTitle>
                        <DialogDescription>Une vente réalisée avec un sous-traitant ou un revendeur.</DialogDescription>
                    </DialogHeader>
                    <Field id="sale-offer" label="Formation partenaire *" error={errors.partner_offer_id}>
                        <select id="sale-offer" className={SELECT} value={data.partner_offer_id} onChange={(e) => pickOffer(e.target.value)}>
                            <option value="">Choisissez une formation</option>
                            {offers
                                .filter((o) => !o.archived || o.id === data.partner_offer_id)
                                .map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.label} · {o.partner} ({DIRECTIONS[o.direction]})
                                    </option>
                                ))}
                        </select>
                    </Field>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Field
                            id="sale-client-org"
                            label={offer?.direction === 'resale' ? 'Client (entreprise, facultatif)' : 'Client (entreprise)'}
                            error={errors.organisation_id}
                        >
                            <FichePicker
                                id="sale-client-org"
                                kind="organisation"
                                value={data.organisation_id ? client : null}
                                onPick={(p) => pickClient('organisation', p)}
                                placeholder="Rechercher une entreprise"
                                searchUrl={CLIENTS_URL}
                            />
                        </Field>
                        <Field id="sale-client-person" label="ou particulier" error={errors.person_id}>
                            <FichePicker
                                id="sale-client-person"
                                kind="person"
                                value={data.person_id ? client : null}
                                onPick={(p) => pickClient('person', p)}
                                placeholder="Rechercher une personne"
                                searchUrl={CLIENTS_URL}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Field id="sale-date" label="Date de la formation *" error={errors.performed_on}>
                            <Input id="sale-date" type="date" value={data.performed_on} onChange={(e) => setData('performed_on', e.target.value)} />
                        </Field>
                        <Field id="sale-quantity" label={`Quantité${offer?.unit ? ` (${offer.unit.toLowerCase()})` : ''} *`} error={errors.quantity}>
                            <Input
                                id="sale-quantity"
                                inputMode="decimal"
                                value={data.quantity}
                                onChange={(e) => setData('quantity', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Field id="sale-price" label="Prix de vente HT par unité (€)" error={errors.unit_price}>
                            <Input
                                id="sale-price"
                                inputMode="decimal"
                                value={data.unit_price}
                                onChange={(e) => setData('unit_price', e.target.value)}
                            />
                        </Field>
                        <Field
                            id="sale-fees"
                            label="Frais annexes HT (€)"
                            error={errors.fees}
                            hint="Déplacement, salle, supports, repas à votre charge."
                        >
                            <Input
                                id="sale-fees"
                                inputMode="decimal"
                                value={data.fees}
                                onChange={(e) => setData('fees', e.target.value)}
                                placeholder="0,00"
                            />
                        </Field>
                    </div>
                    <ShareFields
                        prefix="sale"
                        mode={data.share_mode}
                        amount={data.share_amount}
                        rate={data.share_rate}
                        errors={errors}
                        onMode={(m) => setData('share_mode', m)}
                        onAmount={(v) => setData('share_amount', v)}
                        onRate={(v) => setData('share_rate', v)}
                    />
                    <div className="grid gap-2 sm:grid-cols-2">
                        {offer?.direction === 'resale' && (
                            <Field id="sale-invoiced-by" label="Qui facture le client ?">
                                <select
                                    id="sale-invoiced-by"
                                    className={SELECT}
                                    value={data.invoiced_by}
                                    onChange={(e) => setData('invoiced_by', e.target.value)}
                                >
                                    <option value="partner">Le revendeur</option>
                                    <option value="us">L'organisme</option>
                                </select>
                            </Field>
                        )}
                        <Field id="sale-das" label="DAS" error={errors.das_id}>
                            <select id="sale-das" className={SELECT} value={data.das_id} onChange={(e) => setData('das_id', e.target.value)}>
                                <option value="">Aucun</option>
                                {das.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {users.length > 0 && (
                            <Field id="sale-responsible" label="Responsable" error={errors.responsible_user_id}>
                                <select
                                    id="sale-responsible"
                                    className={SELECT}
                                    value={data.responsible_user_id}
                                    onChange={(e) => setData('responsible_user_id', e.target.value)}
                                >
                                    <option value="">{sale ? 'Inchangé' : 'Moi'}</option>
                                    {users.map((u) => (
                                        <option key={u.value} value={u.value}>
                                            {u.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                    </div>
                    {preview && (
                        <dl className="bg-muted/50 grid grid-cols-2 gap-x-4 gap-y-1 rounded-md p-3 text-sm" aria-live="polite">
                            <dt className="text-muted-foreground">Prix de vente</dt>
                            <dd className="text-right tabular-nums">{formatCents(preview.sale)}</dd>
                            <dt className="text-muted-foreground">Part du partenaire</dt>
                            <dd className="text-right tabular-nums">{formatCents(preview.share)}</dd>
                            <dt className="font-semibold">Marge prévue</dt>
                            <dd className="text-right font-semibold tabular-nums">{formatCents(preview.margin)}</dd>
                            <dt className="text-muted-foreground">Taux de marque · de marge</dt>
                            <dd className="text-right tabular-nums">
                                {preview.markup === null ? '—' : formatRate(preview.markup)} ·{' '}
                                {preview.marginRate === null ? '—' : formatRate(preview.marginRate)}
                            </dd>
                        </dl>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** The actual share: the partner's invoice, the commission paid, or the amount received from a reseller. */
export function PartnerActualDialog({ open, sale, onClose }: { open: boolean; sale: SaleRow | null; onClose: () => void }) {
    const received = sale?.direction === 'resale' && sale.invoiced_by === 'partner';
    const form = useForm({ actual_share: '', received: '', actual_reference: '' });
    const { data, setData, errors, processing } = form;

    useEffect(() => {
        if (!open || !sale) return;
        form.clearErrors();
        form.setData({
            actual_share: sale.actual ? centsField(sale.share_cents) : '',
            received: sale.actual ? centsField(sale.sale_cents - sale.share_cents) : '',
            actual_reference: sale.actual_reference ?? '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, sale]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (sale) form.put(route('crm.partners.sales.actual', sale.id), { preserveScroll: true, onSuccess: () => onClose() });
    };

    const label = received
        ? 'Montant reçu du revendeur HT (€)'
        : sale?.direction === 'resale'
          ? 'Commission versée HT (€)'
          : 'Montant de la facture du sous-traitant HT (€)';

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>Saisir le réel</DialogTitle>
                        <DialogDescription>
                            {sale
                                ? `${sale.label ?? ''} · prix de vente ${formatCents(sale.sale_cents)}, part prévue ${formatCents(sale.planned_share_cents)}.`
                                : ''}{' '}
                            Laissez vide pour revenir au prévu.
                        </DialogDescription>
                    </DialogHeader>
                    <Field id="actual-amount" label={label} error={received ? errors.received : errors.actual_share}>
                        <Input
                            id="actual-amount"
                            inputMode="decimal"
                            value={received ? data.received : data.actual_share}
                            onChange={(e) => setData(received ? 'received' : 'actual_share', e.target.value)}
                        />
                    </Field>
                    <Field id="actual-reference" label="N° de la facture du partenaire" error={errors.actual_reference}>
                        <Input
                            id="actual-reference"
                            maxLength={100}
                            value={data.actual_reference}
                            onChange={(e) => setData('actual_reference', e.target.value)}
                        />
                    </Field>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** A partner offer used by sales: archive it, or (right « Supprimer les formations partenaires ») delete it with its sales, on a reason. */
export function PartnerOfferDeleteDialog({ offer, canDelete, onClose }: { offer: OfferRow | null; canDelete: boolean; onClose: () => void }) {
    const { data, setData, delete: destroy, processing, errors, reset, clearErrors } = useForm({ reason: '' });
    const close = () => {
        reset();
        clearErrors();
        onClose();
    };
    if (!offer) return null;
    const url = route('crm.partners.offers.destroy', offer.id);
    const archive = () => router.delete(url, { preserveScroll: true, onSuccess: close });
    const remove = (e: React.FormEvent) => {
        e.preventDefault();
        destroy(url, { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && close()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Retirer « {offer.label} »</DialogTitle>
                    <DialogDescription>
                        {offer.sales_count} mouvement{offer.sales_count > 1 ? 's utilisent' : ' utilise'} cette formation. L’archiver la retire de la
                        saisie et garde les mouvements.
                        {canDelete && ' La supprimer efface aussi ses mouvements, qui sortent des totaux et de la marge.'}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={remove} className="grid gap-4">
                    {canDelete && (
                        <div className="grid gap-1">
                            <Label htmlFor="deletion-reason">Justification de la suppression</Label>
                            <textarea
                                id="deletion-reason"
                                className="border-input bg-background min-h-20 rounded-md border p-2 text-sm"
                                maxLength={500}
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                            />
                            <InputError message={errors.reason} />
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={close}>
                            Annuler
                        </Button>
                        <Button type="button" variant="outline" disabled={processing} onClick={archive}>
                            Archiver
                        </Button>
                        {canDelete && (
                            <Button type="submit" variant="destructive" disabled={processing || data.reason.trim() === ''}>
                                Supprimer avec les mouvements
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
