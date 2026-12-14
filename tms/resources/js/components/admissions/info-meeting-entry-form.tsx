import { EntrySituationFields, type SituationValues } from '@/components/admissions/entry-situation-fields';
import { OptionSelect, TextField, textareaClass } from '@/components/admissions/fields';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type EntryData, type EntryFormFields } from '@/types/info-meetings';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';

/**
 * A group of fields: a white card with its title on the public form (phone,
 * DESIGN.md utility card), a plain titled group in « Ajouter une personne ».
 */
function Section({ title, hint, publicLayout, children }: { title: string; hint?: string; publicLayout: boolean; children: React.ReactNode }) {
    if (!publicLayout) {
        return (
            <fieldset className="grid gap-4">
                <legend className="mb-1 text-sm font-semibold">{title}</legend>
                {children}
            </fieldset>
        );
    }

    return (
        <section className="bg-card grid gap-4 rounded-lg border p-5 sm:p-6">
            <div className="grid gap-1">
                <h2 className="text-[21px] leading-tight font-semibold tracking-tight">{title}</h2>
                {hint && <p className="text-muted-foreground text-sm">{hint}</p>}
            </div>
            {children}
        </section>
    );
}

/**
 * The record of an attendee of an information meeting: the same fields on
 * the public form (phone) and in « Ajouter une personne ». One column, large
 * inputs, native date picker.
 */
export function InfoMeetingEntryForm({
    fields,
    data,
    setField,
    errors,
    withConsent,
    publicLayout = false,
}: {
    fields: EntryFormFields;
    data: EntryData;
    setField: <K extends keyof EntryData>(key: K, value: EntryData[K]) => void;
    errors: Record<string, string | undefined>;
    /** The consent box (the public form; a manager collects it orally). */
    withConsent: boolean;
    /** The candidate's phone: cards, large touch targets, the Région part folded. */
    publicLayout?: boolean;
}) {
    const text = (key: keyof EntryData, label: string, props: React.ComponentProps<typeof Input> = {}) => (
        <div className="grid gap-1">
            <Label htmlFor={`entry-${key}`}>
                {label}
                {props.required && publicLayout && (
                    <span aria-hidden="true" className="text-muted-foreground">
                        {' '}
                        *
                    </span>
                )}
            </Label>
            <Input
                id={`entry-${key}`}
                className={publicLayout ? 'h-12 text-[17px]' : 'h-11 text-base'}
                value={data[key] as string}
                onChange={(e) => setField(key, e.target.value as never)}
                {...props}
            />
            <InputError message={errors[key]} />
        </div>
    );
    const trainingError = errors.training_ids ?? Object.entries(errors).find(([k]) => k.startsWith('training_ids.'))?.[1];
    const setCustom = (id: string, value: string | boolean) => setField('custom_values', { ...data.custom_values, [id]: value });
    const region = data.region ?? {};
    const setRegion = (key: string, value: string | boolean | null) => setField('region', { ...region, [key]: value });
    const regionErrors = Object.fromEntries(
        Object.entries(errors)
            .filter(([k]) => k.startsWith('region.'))
            .map(([k, v]) => [k.slice('region.'.length), v]),
    );
    const regionAnswered = Object.values(region).some((v) => v !== null && v !== '' && v !== undefined);
    const [regionOpen, setRegionOpen] = useState(!publicLayout || regionAnswered || Object.keys(regionErrors).length > 0);
    // A ticked training funded by the Région: the answers are compulsory, the part stays open.
    const regionRequired = withConsent && (fields.region?.required_for ?? []).some((id) => data.training_ids.includes(id));
    const regionShown = regionOpen || regionRequired;
    const countries = (fields.region?.countries ?? []).map((c) => ({ value: c.code, label: c.label }));
    const regionText = (key: string, label: string) => (
        <TextField
            id={`entry-region-${key}`}
            label={label}
            value={(region[key] as string | null | undefined) ?? ''}
            onChange={(v) => setRegion(key, v)}
            error={regionErrors[key]}
        />
    );

    const regionFields = fields.region && (
        <>
            {regionText('birth_name', 'Nom de naissance (s’il diffère)')}
            <OptionSelect
                id="entry-region-nationality"
                label="Nationalité"
                value={(region.nationality as string | null | undefined) ?? null}
                options={countries}
                onChange={(v) => setRegion('nationality', v)}
                error={regionErrors.nationality}
            />
            <OptionSelect
                id="entry-region-birth_country"
                label="Pays de naissance"
                value={(region.birth_country as string | null | undefined) ?? null}
                options={countries}
                onChange={(v) => setRegion('birth_country', v)}
                error={regionErrors.birth_country}
            />
            {regionText('birth_place', 'Commune de naissance')}
            {regionText('birth_insee_code', 'Code INSEE de la commune de naissance (si vous le connaissez)')}
            {fields.region.nir && regionText('nir', 'N° de sécurité sociale')}
            <EntrySituationFields
                values={region as SituationValues}
                set={(key, value) => setRegion(key, value)}
                lists={fields.region.lists}
                errors={regionErrors}
                idPrefix="entry-region"
            />
        </>
    );

    return (
        <div className={publicLayout ? 'grid gap-4' : 'grid gap-6'}>
            <Section title="Vous" publicLayout={publicLayout}>
                <OptionSelect
                    id="entry-civility"
                    label="Civilité"
                    value={data.civility}
                    options={fields.civilities}
                    onChange={(v) => setField('civility', v)}
                    error={errors.civility}
                />
                {text('first_name', 'Prénom', { autoComplete: 'given-name', required: true })}
                {text('last_name', 'Nom', { autoComplete: 'family-name', required: true })}
                {text('birth_date', 'Date de naissance', { type: 'date', autoComplete: 'bday', required: true })}
            </Section>
            <Section title="Pour vous joindre" publicLayout={publicLayout}>
                {text('mobile', 'Téléphone portable', { type: 'tel', autoComplete: 'tel', inputMode: 'tel', required: true })}
                {text('email', 'Adresse e-mail', { type: 'email', autoComplete: 'email', inputMode: 'email', required: true })}
                {text('address_line1', 'Adresse', { autoComplete: 'address-line1' })}
                {text('address_line2', 'Complément d’adresse', { autoComplete: 'address-line2' })}
                {text('postal_code', 'Code postal', { autoComplete: 'postal-code', inputMode: 'numeric', required: true })}
                {text('city', 'Ville', { autoComplete: 'address-level2', required: true })}
            </Section>
            <Section title="Votre parcours" publicLayout={publicLayout}>
                <OptionSelect
                    id="entry-situation"
                    label="Situation actuelle"
                    value={data.professional_situation_id}
                    options={fields.situations}
                    onChange={(v) => setField('professional_situation_id', v)}
                    error={errors.professional_situation_id}
                />
                <OptionSelect
                    id="entry-level"
                    label="Niveau de diplôme"
                    value={data.education_level_id}
                    options={fields.education_levels}
                    onChange={(v) => setField('education_level_id', v)}
                    error={errors.education_level_id}
                />
                {text('last_diploma', 'Dernier diplôme obtenu (facultatif)')}
                {text('france_travail_id', 'Identifiant France Travail (facultatif)')}
            </Section>

            <Section
                title="Formation(s) qui m’intéressent"
                hint={publicLayout ? 'Cochez une ou plusieurs formations.' : undefined}
                publicLayout={publicLayout}
            >
                <div className="grid gap-2">
                    {fields.training_options.map((t) => (
                        <label
                            key={t.value}
                            className={
                                publicLayout
                                    ? 'has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:ring-primary flex min-h-12 items-center gap-3 rounded-lg border px-4 py-3 text-[17px] has-[[data-state=checked]]:ring-1'
                                    : 'flex min-h-11 items-center gap-3 text-base'
                            }
                        >
                            <Checkbox
                                checked={data.training_ids.includes(t.value)}
                                onCheckedChange={(c) =>
                                    setField(
                                        'training_ids',
                                        c === true ? [...data.training_ids, t.value] : data.training_ids.filter((id) => id !== t.value),
                                    )
                                }
                            />
                            {t.label}
                        </label>
                    ))}
                </div>
                <InputError message={trainingError} />
            </Section>

            {fields.custom_fields.length > 0 && (
                <Section title="Informations complémentaires" publicLayout={publicLayout}>
                    {fields.custom_fields.map((f) => {
                        const value = data.custom_values[f.id] ?? (f.type === 'boolean' ? false : '');
                        const error = errors[`custom_values.${f.id}`];
                        if (f.type === 'boolean') {
                            return (
                                <label key={f.id} className="flex min-h-11 items-center gap-3 text-base">
                                    <Checkbox checked={value === true} onCheckedChange={(c) => setCustom(f.id, c === true)} />
                                    {f.label}
                                </label>
                            );
                        }
                        if (f.type === 'choice') {
                            return (
                                <OptionSelect
                                    key={f.id}
                                    id={`entry-cf-${f.id}`}
                                    label={f.label}
                                    value={(value as string) || null}
                                    options={(f.options ?? []).map((o) => ({ value: o, label: o }))}
                                    onChange={(v) => setCustom(f.id, v ?? '')}
                                    error={error}
                                />
                            );
                        }
                        if (f.type === 'textarea') {
                            return (
                                <div key={f.id} className="grid gap-1">
                                    <Label htmlFor={`entry-cf-${f.id}`}>{f.label}</Label>
                                    <textarea
                                        id={`entry-cf-${f.id}`}
                                        rows={3}
                                        className={textareaClass}
                                        value={String(value)}
                                        onChange={(e) => setCustom(f.id, e.target.value)}
                                    />
                                    <InputError message={error} />
                                </div>
                            );
                        }
                        return (
                            <div key={f.id} className="grid gap-1">
                                <Label htmlFor={`entry-cf-${f.id}`}>{f.label}</Label>
                                <Input
                                    id={`entry-cf-${f.id}`}
                                    className="h-11 text-base"
                                    type={f.type === 'date' ? 'date' : 'text'}
                                    inputMode={f.type === 'number' ? 'decimal' : undefined}
                                    value={String(value)}
                                    onChange={(e) => setCustom(f.id, e.target.value)}
                                />
                                <InputError message={error} />
                            </div>
                        );
                    })}
                </Section>
            )}

            {fields.region &&
                (publicLayout ? (
                    <Collapsible open={regionShown} onOpenChange={setRegionOpen} asChild>
                        <section className="bg-card grid gap-4 rounded-lg border p-5 sm:p-6">
                            <div className="grid gap-1">
                                <h2 className="text-[21px] leading-tight font-semibold tracking-tight">Votre situation</h2>
                                <p className="text-muted-foreground text-sm">
                                    {regionRequired
                                        ? 'Obligatoire : la formation que vous avez cochée est financée par la Région, qui demande ces renseignements. Seuls le nom de naissance, la commune de naissance, le code INSEE, le n° de sécurité sociale et le détail du dernier emploi restent facultatifs.'
                                        : 'Facultatif. Ces renseignements sont demandés par le financeur de la formation ; vous pourrez les compléter plus tard.'}
                                </p>
                            </div>
                            {!regionRequired && (
                                <CollapsibleTrigger asChild>
                                    <Button type="button" variant="outline" className="h-11 justify-between rounded-full px-5">
                                        {regionShown ? 'Masquer ces questions' : 'Répondre maintenant'}
                                        <ChevronDown className={`size-4 transition-transform ${regionShown ? 'rotate-180' : ''}`} />
                                    </Button>
                                </CollapsibleTrigger>
                            )}
                            <CollapsibleContent className="grid gap-4">{regionFields}</CollapsibleContent>
                        </section>
                    </Collapsible>
                ) : (
                    <Section title="Votre situation (facultatif)" publicLayout={false}>
                        <p className="text-muted-foreground text-sm">
                            Ces renseignements sont demandés par le financeur de la formation. Vous pourrez les compléter plus tard.
                        </p>
                        {regionFields}
                    </Section>
                ))}

            {withConsent && (
                <div className={publicLayout ? 'bg-card grid gap-1 rounded-lg border p-5 sm:p-6' : 'grid gap-1'}>
                    <label className={publicLayout ? 'flex items-start gap-3 text-[17px]' : 'flex items-start gap-3 text-base'}>
                        <Checkbox className="mt-1" checked={data.consent} onCheckedChange={(c) => setField('consent', c === true)} />
                        J’accepte que mes données soient utilisées pour étudier ma candidature.
                    </label>
                    <InputError message={errors.consent} />
                </div>
            )}
        </div>
    );
}
