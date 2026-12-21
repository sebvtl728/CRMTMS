import InputError from '@/components/input-error';
import { FichePicker, type Picked } from '@/components/sessions/fiche-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useState } from 'react';

interface NewOrganisation {
    name: string;
    siret: string;
    postal_code: string;
    city: string;
    email: string;
    phone: string;
}

const EMPTY: NewOrganisation = { name: '', siret: '', postal_code: '', city: '', email: '', phone: '' };

function csrf(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
}

/**
 * An entreprise of the CRM (search) or a new one created on the spot (a
 * similar entreprise is reported first, a known SIRET refused).
 */
export function OrganisationPickerWithCreate({
    id,
    value,
    onPick,
    searchUrl,
    createUrl,
}: {
    id: string;
    value: Picked | null;
    onPick: (p: Picked | null) => void;
    searchUrl: string;
    createUrl: string;
}) {
    const [creating, setCreating] = useState(false);
    const [draft, setDraft] = useState<NewOrganisation>(EMPTY);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [duplicates, setDuplicates] = useState<{ id: string; label: string; reason_label: string }[]>([]);
    const [processing, setProcessing] = useState(false);

    const close = () => {
        setCreating(false);
        setDraft(EMPTY);
        setErrors({});
        setDuplicates([]);
    };

    const create = async (confirm: boolean) => {
        setErrors({});
        setProcessing(true);
        try {
            const response = await fetch(createUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
                credentials: 'same-origin',
                body: JSON.stringify({ ...draft, confirm_duplicate: confirm }),
            });
            const json = await response.json().catch(() => ({}));
            if (response.status === 409) {
                setDuplicates(json.duplicates ?? []);
                return;
            }
            if (response.status === 422) {
                const errs: Record<string, string> = {};
                Object.entries((json.errors ?? {}) as Record<string, string[]>).forEach(([k, v]) => (errs[k] = v[0]));
                setErrors(errs);
                return;
            }
            if (response.ok) {
                onPick({ id: json.id, label: json.label });
                close();
                return;
            }
            setErrors({ name: 'L’entreprise n’a pas pu être créée. Réessayez.' });
        } finally {
            setProcessing(false);
        }
    };

    const field = (key: keyof NewOrganisation, label: string, type = 'text') => (
        <div className="grid gap-1">
            <Label htmlFor={`${id}-${key}`}>{label}</Label>
            <Input id={`${id}-${key}`} type={type} value={draft[key]} onChange={(e) => setDraft({ ...draft, [key]: e.target.value })} />
            <InputError message={errors[key]} />
        </div>
    );

    if (creating) {
        return (
            <div className="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
                <div className="sm:col-span-2">{field('name', 'Nom de l’entreprise *')}</div>
                {field('siret', 'SIRET')}
                {field('phone', 'Téléphone')}
                {field('postal_code', 'Code postal')}
                {field('city', 'Ville')}
                <div className="sm:col-span-2">{field('email', 'E-mail', 'email')}</div>
                {duplicates.length > 0 && (
                    <div role="alert" className="grid gap-2 rounded-md border p-3 text-sm sm:col-span-2">
                        <p>Des entreprises similaires existent déjà :</p>
                        <ul className="grid gap-1">
                            {duplicates.map((d) => (
                                <li key={d.id}>
                                    <button
                                        type="button"
                                        className="text-primary min-h-11 text-left underline"
                                        onClick={() => {
                                            onPick({ id: d.id, label: d.label });
                                            close();
                                        }}
                                    >
                                        {d.label}
                                    </button>
                                    <span className="text-muted-foreground"> · {d.reason_label}</span>
                                </li>
                            ))}
                        </ul>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 justify-self-start"
                            disabled={processing}
                            onClick={() => create(true)}
                        >
                            Créer quand même
                        </Button>
                    </div>
                )}
                <div className="flex gap-2 sm:col-span-2">
                    <Button type="button" className="min-h-11" disabled={processing} onClick={() => create(false)}>
                        Créer
                    </Button>
                    <Button type="button" variant="ghost" className="min-h-11" onClick={close}>
                        Annuler
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <div className="grid gap-2">
            <FichePicker id={id} kind="organisation" value={value} onPick={onPick} placeholder="Rechercher une entreprise" searchUrl={searchUrl} />
            {!value && (
                <Button type="button" variant="outline" className="min-h-11 justify-self-start" onClick={() => setCreating(true)}>
                    Créer l’entreprise
                </Button>
            )}
        </div>
    );
}
