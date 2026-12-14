import { OptionSelect, TextField } from '@/components/admissions/fields';
import { type EntrySituation, type RegionLists } from '@/types/admissions';

/** Values as the forms hold them: booleans as true/false/null, years as typed text. */
export type SituationValues = Partial<Record<keyof EntrySituation, string | boolean | number | null>>;

const YES_NO = [
    { value: '1', label: 'Oui' },
    { value: '0', label: 'Non' },
];

/**
 * The situation of a candidate at entry (Région trainee import): France
 * Travail, allowances, schooling, certification, last job. Every field is
 * optional; the same fields on the candidature page and on the public form
 * of an information meeting.
 */
export function EntrySituationFields({
    values,
    set,
    lists,
    errors,
    disabled,
    idPrefix = 'situation',
}: {
    values: SituationValues;
    set: (key: keyof EntrySituation, value: string | boolean | null) => void;
    lists: RegionLists;
    errors: Record<string, string | undefined>;
    disabled?: boolean;
    idPrefix?: string;
}) {
    const yesNo = (key: keyof EntrySituation, label: string) => {
        const v = values[key];
        return (
            <OptionSelect
                id={`${idPrefix}-${key}`}
                label={label}
                value={v === true ? '1' : v === false ? '0' : null}
                options={YES_NO}
                onChange={(next) => set(key, next === null ? null : next === '1')}
                error={errors[key]}
                disabled={disabled}
            />
        );
    };
    const list = (key: keyof EntrySituation, label: string, options: RegionLists[keyof RegionLists]) => (
        <OptionSelect
            id={`${idPrefix}-${key}`}
            label={label}
            value={(values[key] as string | null | undefined) ?? null}
            options={options}
            onChange={(next) => set(key, next)}
            error={errors[key]}
            disabled={disabled}
        />
    );
    const text = (key: keyof EntrySituation, label: string, type = 'text') => (
        <TextField
            id={`${idPrefix}-${key}`}
            type={type}
            label={label}
            value={values[key] === null || values[key] === undefined ? '' : String(values[key])}
            onChange={(next) => set(key, next)}
            error={errors[key]}
            disabled={disabled}
        />
    );

    return (
        <>
            {yesNo('france_travail_registered', 'Inscrit(e) à France Travail')}
            {values.france_travail_registered === true && text('france_travail_registered_on', 'Date d’inscription à France Travail', 'date')}
            {yesNo('are_beneficiary', 'Bénéficiaire de l’ARE')}
            {yesNo('rsa_beneficiary', 'Bénéficiaire du RSA')}
            {yesNo('aah_beneficiary', 'Bénéficiaire de l’AAH')}
            {yesNo('other_allowance_beneficiary', 'Bénéficiaire d’une autre allocation')}
            {yesNo('recent_school_leaver', 'Sorti(e) du système scolaire depuis moins d’un an')}
            {list('last_class_id', 'Dernière classe suivie', lists.region_last_class)}
            {text('last_class_year', 'Année de la dernière classe')}
            {list('certification_id', 'Certification la plus élevée obtenue', lists.region_certification)}
            {list('certification_level_id', 'Niveau de cette certification', lists.region_school_level)}
            {text('certification_year', 'Année d’obtention')}
            {text('last_job_title', 'Dernier emploi occupé')}
            {list('socio_category_id', 'Catégorie socioprofessionnelle de ce dernier emploi', lists.region_socio_category)}
            {list('contract_type_id', 'Type de contrat', lists.region_contract_type)}
            {list('contract_duration_id', 'Durée du dernier contrat', lists.region_contract_duration)}
            {text('contract_end_year', 'Année de fin de ce contrat')}
            {list('professional_domain_id', 'Domaine de la plus longue expérience professionnelle', lists.region_professional_domain)}
        </>
    );
}
