import InputError from '@/components/input-error';
import { TraineeSearch } from '@/components/sessions/enrolment-dialog';
import { emptyPerson, NewPersonFields, newPersonLabel, type NewPerson } from '@/components/sessions/new-person-fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDay, type Option } from '@/lib/crm';
import { router } from '@inertiajs/react';
import { LoaderCircle, Plus, X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

/** Choices of « Inscrire des particuliers » (IndividualDossiers::options). */
export interface IndividualDossiersOptions {
    /** French decimal (« 1 850,00 »), empty when the training has no price. */
    unit_price: string;
    companies: Option[];
    funders: Option[];
    funding_types: Option[];
    funding_statuses: Option[];
    funding_status: string;
    /**
     * The funding another module proposes (Marches: the buyer of the lot the
     * session is filed under, agreed, at the price of the lot; unit_price
     * null when typed); null without one.
     */
    proposal: {
        name: string;
        label: string;
        funder_organisation_id: string;
        funding_type_id: string | null;
        status: string;
        unit_price: string | null;
    } | null;
}

/** A person of the list: one of the CRM, or one to create (by its ref). */
type Row = { key: number } & ({ person: { id: string; label: string } } | { ref: string });

let nextKey = 1;

/**
 * « Inscrire des particuliers »: for job seekers and individuals, one
 * dossier per person (she is the contractant, flagged « Particulier »), at
 * the price of the training, her enrolment on the session and, with a
 * funder, the funding of her dossier - one request, all or nothing.
 */
export function IndividualDossiersDialog({
    sessionId,
    sessionStart,
    options,
    onClose,
}: {
    sessionId: string;
    sessionStart: string;
    options: IndividualDossiersOptions;
    onClose: () => void;
}) {
    const proposal = options.proposal;
    const [companyId, setCompanyId] = useState(options.companies[0]?.value ?? '');
    const [unitPrice, setUnitPrice] = useState(proposal?.unit_price ?? options.unit_price);
    const [enteredOn, setEnteredOn] = useState('');
    const [funderId, setFunderId] = useState(proposal?.funder_organisation_id ?? '');
    const [typeId, setTypeId] = useState(proposal?.funding_type_id ?? '');
    const [status, setStatus] = useState(proposal?.status ?? options.funding_status);
    // « Financé par le marché »: checked on a proposal; unchecking or another funder leaves the market.
    const [market, setMarket] = useState(proposal !== null);
    const toggleMarket = (on: boolean) => {
        if (!proposal) return;
        setMarket(on);
        setFunderId(on ? proposal.funder_organisation_id : '');
        setTypeId(on ? (proposal.funding_type_id ?? '') : '');
        setStatus(on ? proposal.status : options.funding_status);
        setUnitPrice(on ? (proposal.unit_price ?? unitPrice) : options.unit_price);
    };
    const pickFunder = (v: string) => {
        setFunderId(v);
        if (proposal && v !== proposal.funder_organisation_id) setMarket(false);
    };
    const [rows, setRows] = useState<Row[]>([]);
    const [newPeople, setNewPeople] = useState<Record<string, NewPerson>>({});
    const [draft, setDraft] = useState<NewPerson | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const label = (r: Row) => ('person' in r ? r.person.label : newPersonLabel(newPeople[r.ref]));
    // The errors of the people are keyed by their position: a removal shifts it, so they go with it.
    const remove = (key: number) => {
        setRows((rs) => rs.filter((r) => r.key !== key));
        setErrors((errs) => Object.fromEntries(Object.entries(errs).filter(([k]) => k !== 'trainees' && !k.startsWith('trainees.'))));
    };
    const rowErrors = (j: number) => Object.entries(errors).filter(([k]) => k === `trainees.${j}` || k.startsWith(`trainees.${j}.`));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (rows.length === 0) return;
        router.post(
            route('sessions.individual-dossiers', sessionId),
            {
                company_id: companyId,
                unit_price: unitPrice,
                entered_on: enteredOn,
                funding: funderId
                    ? { funder_organisation_id: funderId, funding_type_id: typeId, status, proposal: market && proposal ? proposal.name : null }
                    : null,
                trainees: rows.map((r) => ('person' in r ? { person_id: r.person.id } : { new_person: { ...newPeople[r.ref], ref: r.ref } })),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errs) => setErrors(errs as Record<string, string>),
                onSuccess: onClose,
            },
        );
    };

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Inscrire des particuliers</DialogTitle>
                        <DialogDescription>
                            Demandeurs d'emploi, particuliers : un dossier par personne (elle en est le contractant), son inscription et, avec un
                            financeur, le financement de son dossier. Les fiches manquantes sont créées « Particulier ».
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="individual_company_id">Société émettrice *</Label>
                            <Select value={companyId || undefined} onValueChange={setCompanyId}>
                                <SelectTrigger id="individual_company_id">
                                    <SelectValue placeholder="Choisissez" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.companies.map((c) => (
                                        <SelectItem key={c.value} value={c.value}>
                                            {c.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.company_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="individual_unit_price">Prix par stagiaire HT (€) *</Label>
                            <Input id="individual_unit_price" inputMode="decimal" value={unitPrice} onChange={(e) => setUnitPrice(e.target.value)} />
                            <InputError message={errors.unit_price} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="individual_entered_on">Date d'entrée</Label>
                            <Input id="individual_entered_on" type="date" value={enteredOn} onChange={(e) => setEnteredOn(e.target.value)} />
                            <p className="text-muted-foreground text-xs">Vide : début de la session ({formatDay(sessionStart)}).</p>
                            <InputError message={errors.entered_on} />
                        </div>
                    </div>

                    <fieldset className="grid gap-3 rounded-md border p-3 sm:grid-cols-3">
                        <legend className="px-1 text-sm font-medium">Financement (facultatif)</legend>
                        {proposal && (
                            <div className="grid gap-1 sm:col-span-3">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={market} onCheckedChange={(v) => toggleMarket(v === true)} />
                                    Financé par le marché
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    {proposal.label}
                                    {market &&
                                        (proposal.unit_price
                                            ? ' : financement accordé de l’acheteur, au prix du lot, rattaché au lot.'
                                            : ' : financement accordé de l’acheteur, rattaché au lot. Le lot est au forfait : indiquez le prix par stagiaire.')}
                                </p>
                                <InputError message={errors['funding.proposal']} />
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="individual_funder">Financeur</Label>
                            <Select value={funderId || 'none'} onValueChange={(v) => pickFunder(v === 'none' ? '' : v)}>
                                <SelectTrigger id="individual_funder">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Aucun</SelectItem>
                                    {options.funders.map((f) => (
                                        <SelectItem key={f.value} value={f.value}>
                                            {f.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors['funding.funder_organisation_id']} />
                        </div>
                        {funderId && (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="individual_funding_type">Type de financeur *</Label>
                                    <Select value={typeId || undefined} onValueChange={setTypeId}>
                                        <SelectTrigger id="individual_funding_type">
                                            <SelectValue placeholder="Choisissez" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.funding_types.map((t) => (
                                                <SelectItem key={t.value} value={t.value}>
                                                    {t.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors['funding.funding_type_id']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="individual_funding_status">État</Label>
                                    <Select value={status} onValueChange={setStatus}>
                                        <SelectTrigger id="individual_funding_status">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.funding_statuses.map((s) => (
                                                <SelectItem key={s.value} value={s.value}>
                                                    {s.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors['funding.status']} />
                                </div>
                                <p className="text-muted-foreground text-xs sm:col-span-3">
                                    Un financement par dossier, du prix par stagiaire, sur tout le dossier.
                                </p>
                            </>
                        )}
                    </fieldset>

                    <div className="grid gap-2">
                        <Label htmlFor="trainee_search">Personnes *</Label>
                        {rows.length > 0 && (
                            <ul className="grid gap-2" aria-label="Personnes à inscrire">
                                {rows.map((r, j) => (
                                    <li key={r.key} className="grid gap-1 rounded-md border px-3 py-2 text-sm">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium">{label(r)}</span>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                aria-label={`Retirer ${label(r)}`}
                                                onClick={() => remove(r.key)}
                                            >
                                                <X className="h-4 w-4" />
                                            </Button>
                                        </div>
                                        {rowErrors(j).map(([k, m]) => (
                                            <InputError key={k} message={m} />
                                        ))}
                                        {'ref' in r && errors[`trainees.${j}`]?.startsWith('Des personnes similaires') && (
                                            <label className="flex items-center gap-2 text-xs">
                                                <input
                                                    type="checkbox"
                                                    checked={newPeople[r.ref]?.confirm_duplicate ?? false}
                                                    onChange={(e) =>
                                                        setNewPeople((p) => ({ ...p, [r.ref]: { ...p[r.ref], confirm_duplicate: e.target.checked } }))
                                                    }
                                                />
                                                Créer quand même
                                            </label>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <InputError message={errors.trainees ?? errors.training_session_id} />
                        <TraineeSearch
                            sessionId={sessionId}
                            organisationId={null}
                            onPick={(p) => {
                                if (!rows.some((r) => 'person' in r && r.person.id === p.id)) {
                                    setRows((rs) => [...rs, { key: nextKey++, person: p }]);
                                }
                            }}
                        />
                        {draft === null ? (
                            <div>
                                <Button type="button" variant="outline" size="sm" onClick={() => setDraft({ ...emptyPerson(), employee: false })}>
                                    <Plus className="h-4 w-4" />
                                    Saisir une personne
                                </Button>
                            </div>
                        ) : (
                            <NewPersonFields
                                index={0}
                                value={draft}
                                employer={null}
                                onChange={(c) => setDraft({ ...draft, ...c })}
                                onCancel={() => setDraft(null)}
                                onAdd={() => {
                                    const ref = `p${nextKey++}`;
                                    setNewPeople((p) => ({ ...p, [ref]: draft }));
                                    setRows((rs) => [...rs, { key: nextKey++, ref }]);
                                    setDraft(emptyPerson());
                                }}
                            />
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Retour
                        </Button>
                        <Button type="submit" disabled={processing || rows.length === 0}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            {rows.length > 1 ? `Créer les ${rows.length} dossiers et inscrire` : 'Créer le dossier et inscrire'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
