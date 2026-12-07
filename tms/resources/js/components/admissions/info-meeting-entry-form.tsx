import { OptionSelect, textareaClass } from '@/components/admissions/fields';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type EntryData, type EntryFormFields } from '@/types/info-meetings';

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
}: {
    fields: EntryFormFields;
    data: EntryData;
    setField: <K extends keyof EntryData>(key: K, value: EntryData[K]) => void;
    errors: Record<string, string | undefined>;
    /** The consent box (the public form; a manager collects it orally). */
    withConsent: boolean;
}) {
    const text = (key: keyof EntryData, label: string, props: React.ComponentProps<typeof Input> = {}) => (
        <div className="grid gap-1">
            <Label htmlFor={`entry-${key}`}>{label}</Label>
            <Input
                id={`entry-${key}`}
                className="h-11 text-base"
                value={data[key] as string}
                onChange={(e) => setField(key, e.target.value as never)}
                {...props}
            />
            <InputError message={errors[key]} />
        </div>
    );
    const trainingError = errors.training_ids ?? Object.entries(errors).find(([k]) => k.startsWith('training_ids.'))?.[1];
    const setCustom = (id: string, value: string | boolean) => setField('custom_values', { ...data.custom_values, [id]: value });

    return (
        <div className="grid gap-4">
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
            {text('mobile', 'Téléphone portable', { type: 'tel', autoComplete: 'tel', inputMode: 'tel', required: true })}
            {text('email', 'Adresse e-mail', { type: 'email', autoComplete: 'email', inputMode: 'email', required: true })}
            {text('address_line1', 'Adresse', { autoComplete: 'address-line1' })}
            {text('address_line2', 'Complément d’adresse', { autoComplete: 'address-line2' })}
            {text('postal_code', 'Code postal', { autoComplete: 'postal-code', inputMode: 'numeric', required: true })}
            {text('city', 'Ville', { autoComplete: 'address-level2', required: true })}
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

            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">Formation(s) qui m’intéressent</legend>
                {fields.training_options.map((t) => (
                    <label key={t.value} className="flex min-h-11 items-center gap-3 text-base">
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
                <InputError message={trainingError} />
            </fieldset>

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

            {withConsent && (
                <div className="grid gap-1">
                    <label className="flex items-start gap-3 text-base">
                        <Checkbox className="mt-1" checked={data.consent} onCheckedChange={(c) => setField('consent', c === true)} />
                        J’accepte que mes données soient utilisées pour étudier ma candidature.
                    </label>
                    <InputError message={errors.consent} />
                </div>
            )}
        </div>
    );
}
