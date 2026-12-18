import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';

export interface Establishment {
    id: string;
    label: string;
    siret: string;
    address_line1: string | null;
    address_postal_code: string | null;
    address_city: string | null;
    uai: string | null;
}

type Errors = { label?: string; siret?: string };

/**
 * The establishments of a company (one SIRET per site): the issuer of an invoice sent to an OPCO is the
 * establishment that trains the apprentice. Sits inside the company form: no nested form, Enter never submits it.
 */
export function EstablishmentsField({ companyId, establishments }: { companyId: string; establishments: Establishment[] }) {
    const [label, setLabel] = useState('');
    const [siret, setSiret] = useState('');
    const [city, setCity] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [rowErrors, setRowErrors] = useState<Record<string, Errors>>({});
    const [saving, setSaving] = useState(false);

    const add = () => {
        setSaving(true);
        router.post(
            route('admin.companies.establishments.store', companyId),
            { label, siret, address_city: city },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setLabel('');
                    setSiret('');
                    setCity('');
                    setErrors({});
                },
                onError: (errs) => setErrors({ label: errs.label, siret: errs.siret }),
                onFinish: () => setSaving(false),
            },
        );
    };

    const update = (e: Establishment, changes: Partial<Establishment>) =>
        router.put(
            route('admin.companies.establishments.update', [companyId, e.id]),
            { ...e, ...changes },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setRowErrors((r) => ({ ...r, [e.id]: {} })),
                onError: (errs) => setRowErrors((r) => ({ ...r, [e.id]: { label: errs.label, siret: errs.siret } })),
            },
        );

    const remove = (e: Establishment) => {
        if (!window.confirm(`Retirer l’établissement « ${e.label} » ? Les factures déjà émises le gardent.`)) return;
        router.delete(route('admin.companies.establishments.destroy', [companyId, e.id]), { preserveScroll: true, preserveState: true });
    };

    const noEnter = (ev: React.KeyboardEvent) => {
        if (ev.key === 'Enter') ev.preventDefault();
    };

    const onBlur = (e: Establishment, key: 'label' | 'siret' | 'address_city') => (ev: React.FocusEvent<HTMLInputElement>) => {
        const value = ev.target.value.trim();
        if (value !== (e[key] ?? '')) update(e, { [key]: value });
    };

    return (
        <div className="grid gap-3">
            <div>
                <Label>Établissements</Label>
                <p className="text-muted-foreground text-xs">
                    Sites de formation qui ont leur propre SIRET (par exemple un second centre). Une facture envoyée à un OPCO porte le SIRET de
                    l’établissement qui forme l’apprenti ; le SIRET de la société reste celui du siège.
                </p>
            </div>
            {establishments.length > 0 && (
                <ul className="divide-y rounded-md border">
                    {establishments.map((e) => (
                        <li key={e.id} className="grid gap-1 p-2">
                            <div className="flex flex-wrap items-center gap-3">
                                <Input
                                    aria-label={`Nom de l’établissement ${e.label}`}
                                    defaultValue={e.label}
                                    maxLength={120}
                                    className="max-w-56"
                                    onKeyDown={noEnter}
                                    onBlur={onBlur(e, 'label')}
                                />
                                <Input
                                    aria-label={`SIRET de l’établissement ${e.label}`}
                                    defaultValue={e.siret}
                                    maxLength={17}
                                    className="max-w-44"
                                    onKeyDown={noEnter}
                                    onBlur={onBlur(e, 'siret')}
                                />
                                <Input
                                    aria-label={`Ville de l’établissement ${e.label}`}
                                    defaultValue={e.address_city ?? ''}
                                    maxLength={120}
                                    placeholder="Ville"
                                    className="max-w-44"
                                    onKeyDown={noEnter}
                                    onBlur={onBlur(e, 'address_city')}
                                />
                                <Button type="button" variant="outline" size="sm" onClick={() => remove(e)}>
                                    Retirer
                                </Button>
                            </div>
                            <InputError message={rowErrors[e.id]?.label} />
                            <InputError message={rowErrors[e.id]?.siret} />
                        </li>
                    ))}
                </ul>
            )}
            <div className="grid gap-2 rounded-md border border-dashed p-3">
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-1">
                        <Label htmlFor="establishment-label" className="text-xs">
                            Nom
                        </Label>
                        <Input
                            id="establishment-label"
                            value={label}
                            maxLength={120}
                            placeholder="Ex. Mayenne"
                            onChange={(ev) => setLabel(ev.target.value)}
                            onKeyDown={noEnter}
                            className="max-w-56"
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="establishment-siret" className="text-xs">
                            SIRET
                        </Label>
                        <Input
                            id="establishment-siret"
                            value={siret}
                            maxLength={17}
                            inputMode="numeric"
                            onChange={(ev) => setSiret(ev.target.value)}
                            onKeyDown={noEnter}
                            className="max-w-44"
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="establishment-city" className="text-xs">
                            Ville
                        </Label>
                        <Input
                            id="establishment-city"
                            value={city}
                            maxLength={120}
                            onChange={(ev) => setCity(ev.target.value)}
                            onKeyDown={noEnter}
                            className="max-w-44"
                        />
                    </div>
                    <Button type="button" variant="outline" onClick={add} disabled={saving}>
                        {saving && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Ajouter l’établissement
                    </Button>
                </div>
                <InputError message={errors.label} />
                <InputError message={errors.siret} />
            </div>
        </div>
    );
}
