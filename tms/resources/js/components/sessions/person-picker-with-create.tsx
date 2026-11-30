import InputError from '@/components/input-error';
import { FichePicker, type Picked } from '@/components/sessions/fiche-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useState } from 'react';

interface NewPerson {
    last_name: string;
    first_name: string;
    email: string;
    phone: string;
}

const EMPTY: NewPerson = { last_name: '', first_name: '', email: '', phone: '' };

function csrf(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
}

/**
 * A person of the CRM (search, the employees of the host entreprise first)
 * or a new one created on the spot (a similar person is reported first).
 */
export function PersonPickerWithCreate({
    id,
    value,
    onPick,
    organisationId,
    searchUrl,
    createUrl,
}: {
    id: string;
    value: Picked | null;
    onPick: (p: Picked | null) => void;
    organisationId?: string;
    searchUrl: string;
    createUrl: string;
}) {
    const [creating, setCreating] = useState(false);
    const [draft, setDraft] = useState<NewPerson>(EMPTY);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [duplicates, setDuplicates] = useState<{ id: string; last_name: string; first_name: string | null }[]>([]);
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
                body: JSON.stringify({ ...draft, organisation_id: organisationId ?? null, confirm_duplicate: confirm }),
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
                onPick({ id: json.id, label: [draft.first_name, draft.last_name].filter(Boolean).join(' ') });
                close();
                return;
            }
            setErrors({ last_name: 'La personne n’a pas pu être créée. Réessayez.' });
        } finally {
            setProcessing(false);
        }
    };

    const field = (key: keyof NewPerson, label: string, type = 'text') => (
        <div className="grid gap-1">
            <Label htmlFor={`${id}-${key}`}>{label}</Label>
            <Input id={`${id}-${key}`} type={type} value={draft[key]} onChange={(e) => setDraft({ ...draft, [key]: e.target.value })} />
            <InputError message={errors[key]} />
        </div>
    );

    if (creating) {
        return (
            <div className="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
                {field('last_name', 'Nom *')}
                {field('first_name', 'Prénom')}
                {field('email', 'E-mail', 'email')}
                {field('phone', 'Téléphone')}
                {duplicates.length > 0 && (
                    <div role="alert" className="grid gap-2 rounded-md border p-3 text-sm sm:col-span-2">
                        <p>Des personnes similaires existent déjà :</p>
                        <ul className="grid gap-1">
                            {duplicates.map((d) => (
                                <li key={d.id}>
                                    <button
                                        type="button"
                                        className="text-primary underline"
                                        onClick={() => {
                                            onPick({ id: d.id, label: [d.first_name, d.last_name].filter(Boolean).join(' ') });
                                            close();
                                        }}
                                    >
                                        {[d.first_name, d.last_name].filter(Boolean).join(' ')}
                                    </button>
                                </li>
                            ))}
                        </ul>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="justify-self-start"
                            disabled={processing}
                            onClick={() => create(true)}
                        >
                            Créer quand même
                        </Button>
                    </div>
                )}
                <div className="flex gap-2 sm:col-span-2">
                    <Button type="button" size="sm" disabled={processing} onClick={() => create(false)}>
                        Créer
                    </Button>
                    <Button type="button" size="sm" variant="ghost" onClick={close}>
                        Annuler
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <div className="grid gap-2">
            <FichePicker
                id={id}
                kind="person"
                organisationId={organisationId}
                value={value}
                onPick={onPick}
                placeholder="Rechercher une personne"
                searchUrl={searchUrl}
            />
            {!value && (
                <Button type="button" variant="outline" size="sm" className="justify-self-start" onClick={() => setCreating(true)}>
                    Créer la personne
                </Button>
            )}
        </div>
    );
}
