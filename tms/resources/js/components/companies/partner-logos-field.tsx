import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';

export interface PartnerLogo {
    id: string;
    name: string;
    is_default: boolean;
    /** served by the administration (never inlined) */
    url: string;
}

const MAX_BYTES = 1024 * 1024;
const MAX_LOGOS = 12;

/**
 * The partner logos of a company (Région, FSE, OPCO…), offered on the contracts and conventions it issues:
 * add one (name, image, offered by default), rename it, change its default, remove it. Sits inside the
 * company form: no nested form, Enter never submits it.
 */
export function PartnerLogosField({ companyId, logos }: { companyId: string; logos: PartnerLogo[] }) {
    const [name, setName] = useState('');
    const [isDefault, setIsDefault] = useState(true);
    const [file, setFile] = useState<File | null>(null);
    const [errors, setErrors] = useState<{ name?: string; logo?: string }>({});
    const [saving, setSaving] = useState(false);
    const [inputKey, setInputKey] = useState(0);

    const add = () => {
        const local: { name?: string; logo?: string } = {};
        if (name.trim() === '') local.name = 'Donnez un nom au logo.';
        if (!file) local.logo = 'Choisissez une image.';
        else if (file.size > MAX_BYTES) local.logo = 'Le logo ne doit pas dépasser 1 Mo.';
        setErrors(local);
        if (local.name || local.logo) return;
        setSaving(true);
        router.post(
            route('admin.companies.partner-logos.store', companyId),
            { name, is_default: isDefault, logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setName('');
                    setFile(null);
                    setIsDefault(true);
                    setInputKey((k) => k + 1);
                },
                onError: (errs) => setErrors({ name: errs.name, logo: errs.logo ?? (errs.name ? undefined : 'Le logo n’a pas pu être enregistré.') }),
                onFinish: () => setSaving(false),
            },
        );
    };

    const update = (logo: PartnerLogo, changes: Partial<Pick<PartnerLogo, 'name' | 'is_default'>>) =>
        router.patch(
            route('admin.companies.partner-logos.update', [companyId, logo.id]),
            { name: changes.name ?? logo.name, is_default: changes.is_default ?? logo.is_default },
            { preserveScroll: true, preserveState: true },
        );

    const remove = (logo: PartnerLogo) => {
        if (!window.confirm(`Retirer le logo « ${logo.name} » ? Les documents déjà émis le gardent.`)) return;
        router.delete(route('admin.companies.partner-logos.destroy', [companyId, logo.id]), { preserveScroll: true, preserveState: true });
    };

    const noEnter = (e: React.KeyboardEvent) => {
        if (e.key === 'Enter') e.preventDefault();
    };

    return (
        <div className="grid gap-3">
            <div>
                <Label>Logos partenaires</Label>
                <p className="text-muted-foreground text-xs">
                    Logos des financeurs et partenaires (Région, FSE, OPCO…) à faire figurer sur les contrats et conventions. Ceux cochés « Par défaut
                    » sont proposés à chaque émission ; le choix se fait au moment d’émettre.
                </p>
            </div>
            {logos.length > 0 && (
                <ul className="divide-y rounded-md border">
                    {logos.map((logo) => (
                        <li key={logo.id} className="flex flex-wrap items-center gap-3 p-2">
                            <img src={logo.url} alt="" className="h-10 w-24 rounded border object-contain p-1" />
                            <Input
                                aria-label={`Nom du logo ${logo.name}`}
                                defaultValue={logo.name}
                                maxLength={120}
                                className="max-w-64"
                                onKeyDown={noEnter}
                                onBlur={(e) => {
                                    const value = e.target.value.trim();
                                    if (value !== '' && value !== logo.name) update(logo, { name: value });
                                }}
                            />
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={logo.is_default} onCheckedChange={(v) => update(logo, { is_default: v === true })} />
                                Par défaut
                            </label>
                            <Button type="button" variant="outline" size="sm" onClick={() => remove(logo)}>
                                Retirer
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {logos.length < MAX_LOGOS ? (
                <div className="grid gap-2 rounded-md border border-dashed p-3">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="grid gap-1">
                            <Label htmlFor="partner-name" className="text-xs">
                                Nom
                            </Label>
                            <Input
                                id="partner-name"
                                value={name}
                                maxLength={120}
                                placeholder="Ex. Région Pays de la Loire"
                                onChange={(e) => setName(e.target.value)}
                                onKeyDown={noEnter}
                                className="max-w-64"
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="partner-file" className="text-xs">
                                Image
                            </Label>
                            <Input
                                key={inputKey}
                                id="partner-file"
                                type="file"
                                accept="image/png,image/jpeg"
                                onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                                className="max-w-xs"
                            />
                        </div>
                        <label className="flex h-9 items-center gap-2 text-sm">
                            <Checkbox checked={isDefault} onCheckedChange={(v) => setIsDefault(v === true)} />
                            Par défaut
                        </label>
                        <Button type="button" variant="outline" onClick={add} disabled={saving}>
                            {saving && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Ajouter le logo
                        </Button>
                    </div>
                    <p className="text-muted-foreground text-xs">PNG ou JPEG, 1 Mo au maximum.</p>
                    <InputError message={errors.name} />
                    <InputError message={errors.logo} />
                </div>
            ) : (
                <p className="text-muted-foreground text-xs">12 logos au maximum : retirez-en un pour en ajouter un autre.</p>
            )}
        </div>
    );
}
