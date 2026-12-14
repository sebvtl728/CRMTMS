import { Choice, Field, type Option } from '@/components/qualite/register-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { formatDate } from '@/lib/crm';
import { sendJson } from '@/lib/sessions';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, RotateCcw } from 'lucide-react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';

type Value = string | number | boolean | null;

interface RegionFormData {
    form: Record<string, Value> & { saved: boolean };
    identity: {
        civility: string | null;
        last_name: string;
        first_name: string | null;
        birth_name: string | null;
        birth_date: string | null;
        nationality: string | null;
        birth_country: string | null;
        birth_place: string | null;
        birth_insee_code: string | null;
        email: string | null;
        mobile: string | null;
        phone: string | null;
        nir: string | null;
        nir_masked: string | null;
        nir_state: string;
        nir_proposed: string | null;
        person_url: string;
    } | null;
    boe: { id?: string | null; state?: string };
    prescriber: {
        label: string | null;
        organisation_id: string | null;
        code: { prescriber_type_id: string; department: string | null; region_key: string | null } | null;
        department_proposed: string | null;
    };
    options: Record<string, { id: string; label: string }[]> & { countries: { code: string; label: string }[] };
    communes: { insee_code: string; name: string }[];
    errors: { column: number; code: string | null; message: string }[];
    can: { update: boolean; sensitive: boolean };
}

const BOOLEAN_OPTIONS: Option[] = [
    { value: '1', label: 'Oui' },
    { value: '0', label: 'Non' },
];

const BOOLEANS = [
    'france_travail_registered',
    'are_beneficiary',
    'other_allowance_beneficiary',
    'rsa_beneficiary',
    'aah_beneficiary',
    'recent_school_leaver',
    'remunerated',
];
const IDENTITY = ['birth_name', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'nir'] as const;

/** A value of the form as the text of an input or a select. */
function asText(value: Value | undefined): string {
    if (value === null || value === undefined) return '';
    if (typeof value === 'boolean') return value ? '1' : '0';

    return String(value);
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-3">
            <h3 className="text-sm font-semibold">{title}</h3>
            <div className="grid gap-3 sm:grid-cols-2">{children}</div>
        </section>
    );
}

/**
 * The Région form of a trainee (Marchés M6b): what the Région trainee import
 * needs beyond the person fiche. Opened from the dossier or the commitment;
 * values proposed by Octopus are marked « proposé » until the first save.
 */
export function RegionEntryFormDialog({
    dossierId,
    enrolmentId,
    name,
    open,
    onClose,
}: {
    dossierId: string;
    enrolmentId: string;
    name: string;
    open: boolean;
    onClose: () => void;
}) {
    const url = `/marches/dossiers/${dossierId}/region-forms/${enrolmentId}`;
    const [data, setData] = useState<RegionFormData | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const [identity, setIdentity] = useState<Record<string, string>>({});
    const [prescriber, setPrescriber] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failed, setFailed] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);

    const load = useCallback(() => {
        sendJson<RegionFormData>('GET', url).then((answer) => {
            if (!answer.data) {
                setFailed(answer.message);
                return;
            }
            const d = answer.data;
            setData(d);
            setValues(
                Object.fromEntries(
                    Object.entries(d.form)
                        .filter(([k]) => k !== 'saved')
                        .map(([k, v]) => [k, asText(v)]),
                ),
            );
            setValues((v) => ({ ...v, boe_id: asText(d.boe.id ?? null) }));
            setIdentity({
                birth_name: d.identity?.birth_name ?? '',
                nationality: d.identity?.nationality ?? '',
                birth_country: d.identity?.birth_country ?? '',
                birth_place: d.identity?.birth_place ?? '',
                birth_insee_code: d.identity?.birth_insee_code ?? '',
                nir: d.identity?.nir ?? d.identity?.nir_proposed ?? '',
            });
            setPrescriber({
                prescriber_type_id: d.prescriber.code?.prescriber_type_id ?? '',
                department: d.prescriber.code?.department ?? d.prescriber.department_proposed ?? '',
                region_key: d.prescriber.code?.region_key ?? '',
            });
            setErrors({});
        });
    }, [url]);

    useEffect(() => {
        if (open) load();
    }, [open, load]);

    const set = (key: string) => (value: string) => setValues((v) => ({ ...v, [key]: value }));

    const changePostalCode = (value: string) => {
        setValues((v) => ({ ...v, postal_code: value }));
        if (!/^\d{5}$/.test(value)) return;
        sendJson<{ insee_code: string; name: string }[]>('GET', `/marches/region/communes?postal_code=${value}`).then((answer) => {
            const communes = answer.data ?? [];
            setData((d) => (d ? { ...d, communes } : d));
            if (communes.length === 1) setValues((v) => ({ ...v, insee_code: communes[0].insee_code, city: communes[0].name }));
        });
    };

    const reloadAddress = () => {
        sendJson<Record<string, string | null>>('POST', `${url}/address-proposal`).then((answer) => {
            if (answer.data) setValues((v) => ({ ...v, ...Object.fromEntries(Object.entries(answer.data!).map(([k, x]) => [k, x ?? ''])) }));
        });
    };

    const save = () => {
        if (!data) return;
        const payload: Record<string, unknown> = {};
        Object.entries(values).forEach(([key, value]) => {
            if (key === 'boe_id' && !data.can.sensitive) return;
            payload[key] = BOOLEANS.includes(key) ? (value === '' ? null : value === '1') : value === '' ? null : value;
        });
        IDENTITY.forEach((key) => {
            const before = key === 'nir' ? (data.identity?.nir ?? '') : (data.identity?.[key] ?? '');
            if (key === 'nir' && !data.can.sensitive) return;
            if (identity[key] !== before) payload[key] = identity[key] === '' ? null : identity[key];
        });
        if (data.prescriber.organisation_id && !data.prescriber.code && prescriber.prescriber_type_id !== '') payload.prescriber = prescriber;

        setSaving(true);
        router.put(url, payload as never, {
            preserveScroll: true,
            preserveState: true,
            onError: (e) => setErrors(e as Record<string, string>),
            onSuccess: () => load(),
            onFinish: () => setSaving(false),
        });
    };

    const options = (list: string): Option[] => (data?.options[list] ?? []).map((o) => ({ value: o.id, label: o.label }));
    const countries: Option[] = (data?.options.countries ?? []).map((c) => ({ value: c.code, label: c.label }));
    const proposed = (key: string) => (data && !data.form.saved && asText(data.form[key]) !== '' ? ' · proposé' : '');
    const text = (key: string, label: string, maxLength?: number) => (
        <Field
            id={`rg-${key}`}
            label={`${label}${proposed(key)}`}
            value={values[key] ?? ''}
            onChange={set(key)}
            error={errors[key]}
            maxLength={maxLength}
        />
    );
    const choice = (key: string, label: string, list: string) => (
        <Choice
            id={`rg-${key}`}
            label={`${label}${proposed(key)}`}
            value={values[key] ?? ''}
            options={options(list)}
            onChange={set(key)}
            error={errors[key]}
            none="—"
        />
    );
    const yesNo = (key: string, label: string) => (
        <Choice
            id={`rg-${key}`}
            label={`${label}${proposed(key)}`}
            value={values[key] ?? ''}
            options={BOOLEAN_OPTIONS}
            onChange={set(key)}
            error={errors[key]}
            none="Non renseigné"
        />
    );

    const person = data?.identity;

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Fiche Région · {name}</DialogTitle>
                    <DialogDescription>Données demandées par la plateforme Région pour l'import des stagiaires.</DialogDescription>
                </DialogHeader>

                {failed && <p className="text-destructive text-sm">{failed}</p>}
                {!data && !failed && <p className="text-muted-foreground text-sm">Chargement…</p>}

                {data && (
                    <div className="grid gap-6">
                        {data.errors.length > 0 ? (
                            <div className="border-border grid gap-1 rounded-md border p-3 text-sm">
                                <p className="flex items-center gap-2 font-semibold">
                                    <AlertTriangle className="size-4" /> {data.errors.length} point{data.errors.length > 1 ? 's' : ''} à compléter
                                </p>
                                <ul className="text-muted-foreground list-disc pl-5">
                                    {data.errors.map((e) => (
                                        <li key={`${e.column}-${e.code}-${e.message}`}>
                                            Colonne {e.column} : {e.message}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : (
                            <Badge variant="secondary" className="w-fit">
                                Fiche Région complète
                            </Badge>
                        )}

                        {person && (
                            <Section title="Identité">
                                <div className="grid gap-1 text-sm sm:col-span-2">
                                    <p>
                                        {person.civility ?? ''} {person.last_name} {person.first_name ?? ''}
                                        {person.birth_date ? ` · né(e) le ${formatDate(person.birth_date)}` : ''}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {[person.mobile, person.phone, person.email].filter(Boolean).join(' · ') || 'Ni téléphone ni courriel'}
                                    </p>
                                    <Link href={person.person_url} className="text-primary w-fit underline-offset-4 hover:underline">
                                        Modifier sur la fiche personne
                                    </Link>
                                </div>
                                <Field
                                    id="rg-birth_name"
                                    label="Nom de naissance"
                                    value={identity.birth_name ?? ''}
                                    onChange={(v) => setIdentity((i) => ({ ...i, birth_name: v }))}
                                    error={errors.birth_name}
                                />
                                <Choice
                                    id="rg-nationality"
                                    label="Nationalité"
                                    value={identity.nationality ?? ''}
                                    options={countries}
                                    onChange={(v) => setIdentity((i) => ({ ...i, nationality: v }))}
                                    error={errors.nationality}
                                    none="—"
                                />
                                <Choice
                                    id="rg-birth_country"
                                    label="Pays de naissance"
                                    value={identity.birth_country ?? ''}
                                    options={countries}
                                    onChange={(v) => setIdentity((i) => ({ ...i, birth_country: v }))}
                                    error={errors.birth_country}
                                    none="—"
                                />
                                <Field
                                    id="rg-birth_place"
                                    label="Commune de naissance"
                                    value={identity.birth_place ?? ''}
                                    onChange={(v) => setIdentity((i) => ({ ...i, birth_place: v }))}
                                    error={errors.birth_place}
                                />
                                <Field
                                    id="rg-birth_insee_code"
                                    label="Code INSEE de naissance"
                                    value={identity.birth_insee_code ?? ''}
                                    onChange={(v) => setIdentity((i) => ({ ...i, birth_insee_code: v }))}
                                    error={errors.birth_insee_code}
                                    maxLength={5}
                                />
                                {data.can.sensitive ? (
                                    <Field
                                        id="rg-nir"
                                        label={`N° de sécurité sociale${person.nir === null && person.nir_proposed ? ' · proposé' : ''}${person.nir_masked ? ` (${person.nir_masked})` : ''}`}
                                        value={identity.nir ?? ''}
                                        onChange={(v) => setIdentity((i) => ({ ...i, nir: v }))}
                                        error={errors.nir}
                                        maxLength={21}
                                    />
                                ) : (
                                    <p className="text-sm">N° de sécurité sociale : {person.nir_state}</p>
                                )}
                            </Section>
                        )}

                        <Section title="Adresse">
                            <div className="sm:col-span-2">
                                <Button type="button" variant="outline" size="sm" onClick={reloadAddress}>
                                    <RotateCcw className="size-4" /> Reprendre l'adresse de la fiche personne
                                </Button>
                            </div>
                            {text('street_number', 'N° de voie', 5)}
                            {choice('street_extension_id', 'Extension', 'region_street_extension')}
                            {choice('street_type_id', 'Type de voie', 'region_street_type')}
                            {text('street_label', 'Libellé de la voie', 255)}
                            {text('address_complement', 'Entrée, immeuble, bâtiment', 255)}
                            {text('address_mention', 'Mention spéciale (BP, CS…)', 255)}
                            <Field
                                id="rg-postal_code"
                                label={`Code postal${proposed('postal_code')}`}
                                value={values.postal_code ?? ''}
                                onChange={changePostalCode}
                                error={errors.postal_code}
                                maxLength={5}
                            />
                            <Choice
                                id="rg-commune"
                                label={`Commune${proposed('city')}`}
                                value={values.insee_code && values.city ? `${values.insee_code}|${values.city}` : ''}
                                options={data.communes.map((c) => ({ value: `${c.insee_code}|${c.name}`, label: `${c.name} (${c.insee_code})` }))}
                                onChange={(v) => {
                                    const [insee, city] = v === '' ? ['', ''] : v.split('|');
                                    setValues((x) => ({ ...x, insee_code: insee, city }));
                                }}
                                error={errors.city ?? errors.insee_code}
                                none="—"
                            />
                            {text('cedex', 'Cedex', 5)}
                        </Section>

                        <Section title="Prescription">
                            <p className="text-sm sm:col-span-2">
                                {data.prescriber.label ? `Prescripteur : ${data.prescriber.label}` : 'Sans prescripteur (« Aucun » dans le fichier).'}
                            </p>
                            {data.prescriber.organisation_id && data.prescriber.code && (
                                <p className="text-muted-foreground text-sm sm:col-span-2">Code Région renseigné sur la fiche de l'organisation.</p>
                            )}
                            {data.prescriber.organisation_id && !data.prescriber.code && (
                                <>
                                    <Choice
                                        id="rg-prescriber-type"
                                        label="Type de prescripteur"
                                        value={prescriber.prescriber_type_id ?? ''}
                                        options={options('region_prescriber_type')}
                                        onChange={(v) => setPrescriber((p) => ({ ...p, prescriber_type_id: v }))}
                                        error={errors['prescriber.prescriber_type_id']}
                                        none="—"
                                    />
                                    <Field
                                        id="rg-prescriber-department"
                                        label="Département"
                                        value={prescriber.department ?? ''}
                                        onChange={(v) => setPrescriber((p) => ({ ...p, department: v }))}
                                        error={errors['prescriber.department']}
                                        maxLength={2}
                                    />
                                    <Field
                                        id="rg-prescriber-key"
                                        label="Clé Région du prescripteur"
                                        value={prescriber.region_key ?? ''}
                                        onChange={(v) => setPrescriber((p) => ({ ...p, region_key: v }))}
                                        error={errors['prescriber.region_key']}
                                        maxLength={20}
                                    />
                                </>
                            )}
                        </Section>

                        <Section title="Situation">
                            {choice('general_objective_id', 'Objectif général', 'region_general_objective')}
                            {choice('professional_situation_id', 'Situation professionnelle', 'region_professional_situation')}
                            {text('other_info', 'Autres informations', 255)}
                        </Section>

                        <Section title="France Travail et allocations">
                            {yesNo('france_travail_registered', 'Inscrit à France Travail')}
                            <Field
                                id="rg-ft-date"
                                label={`Date d'inscription${proposed('france_travail_registered_on')}`}
                                type="date"
                                value={values.france_travail_registered_on ?? ''}
                                onChange={set('france_travail_registered_on')}
                                error={errors.france_travail_registered_on}
                            />
                            {text('france_travail_regional_id', 'Identifiant France Travail régional', 15)}
                            {text('france_travail_national_id', 'Identifiant France Travail national', 15)}
                            {text('ale_code', 'Code identifiant ALE', 15)}
                            {yesNo('are_beneficiary', "Bénéficiaire de l'ARE")}
                            {yesNo('other_allowance_beneficiary', "Bénéficiaire d'une autre allocation")}
                            {yesNo('rsa_beneficiary', 'Bénéficiaire du RSA')}
                            {yesNo('aah_beneficiary', "Bénéficiaire de l'AAH")}
                            {data.can.sensitive ? (
                                choice('boe_id', "Obligation d'emploi (BOE)", 'region_boe')
                            ) : (
                                <p className="text-sm">Obligation d'emploi (BOE) : {data.boe.state}</p>
                            )}
                        </Section>

                        <Section title="Scolarité">
                            {yesNo('recent_school_leaver', "Sortant scolaire (moins d'un an)")}
                            {choice('school_level_id', 'Niveau de fin de scolarité', 'region_school_level')}
                            {choice('last_class_id', 'Dernière classe suivie', 'region_last_class')}
                            {text('last_class_year', 'Année de la dernière classe', 4)}
                            {choice('certification_id', 'Certification la plus élevée', 'region_certification')}
                            {choice('certification_level_id', 'Niveau de cette certification', 'region_school_level')}
                            {text('certification_year', "Année d'obtention", 4)}
                        </Section>

                        <Section title="Dernier emploi">
                            {text('last_job_title', 'Intitulé du dernier emploi', 255)}
                            {choice('socio_category_id', 'Catégorie socioprofessionnelle', 'region_socio_category')}
                            {choice('contract_type_id', 'Type de contrat', 'region_contract_type')}
                            {text('contract_end_year', 'Année de fin de contrat', 4)}
                            {choice('contract_duration_id', 'Durée du dernier contrat', 'region_contract_duration')}
                            {choice('professional_domain_id', 'Domaine professionnel', 'region_professional_domain')}
                            {choice('public_category_id', 'Catégorie de public', 'region_public_category')}
                        </Section>

                        <Section title="Rémunération">
                            {yesNo('remunerated', "Bénéficie d'une rémunération")}
                            {choice('remuneration_type_id', 'Type de rémunération', 'region_remuneration_type')}
                            {choice('social_protection_id', 'Régime de protection sociale', 'region_social_protection')}
                        </Section>
                    </div>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Fermer
                    </Button>
                    {data?.can.update && (
                        <Button type="button" onClick={save} disabled={saving}>
                            Enregistrer
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
