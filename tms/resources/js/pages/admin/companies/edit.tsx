import { EstablishmentsField, type Establishment } from '@/components/companies/establishments-field';
import { PartnerLogosField, type PartnerLogo } from '@/components/companies/partner-logos-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface Option {
    value: string;
    label: string;
}

type CompanyForm = {
    name: string;
    legal_form: string;
    scop_underlying_form: string;
    capital_amount: string;
    capital_variable: boolean;
    siret: string;
    rcs_city: string;
    vat_number: string;
    vat_regime: string;
    nda_number: string;
    training_director: string;
    address_line1: string;
    address_line2: string;
    address_postal_code: string;
    address_city: string;
    address_country: string;
    email: string;
    phone: string;
    is_default: boolean;
    quote_prefix: string;
    quote_validity_days: string;
    quote_terms: string;
    quote_footer: string;
    quote_from_address: string;
    invoice_prefix: string;
    credit_note_prefix: string;
    payment_terms_days: string;
    invoice_footer: string;
    bank_name: string;
    iban: string;
    bic: string;
};

interface CompanyData
    extends Omit<
        CompanyForm,
        | 'scop_underlying_form'
        | 'capital_amount'
        | 'quote_validity_days'
        | 'quote_terms'
        | 'quote_footer'
        | 'quote_from_address'
        | 'payment_terms_days'
        | 'invoice_footer'
        | 'bank_name'
        | 'iban'
        | 'bic'
    > {
    id: string;
    scop_underlying_form: string | null;
    capital_amount: string | null;
    quote_validity_days: number;
    quote_terms: string | null;
    quote_footer: string | null;
    quote_from_address: string | null;
    payment_terms_days: number;
    invoice_footer: string | null;
    bank_name: string | null;
    iban: string | null;
    bic: string | null;
    /** data URI of the current logo, null without one */
    logo: string | null;
    /** data URI of the signature and stamp printed on the training documents, null without one */
    signature: string | null;
    /** partner logos offered on the contracts and conventions */
    partner_logos: PartnerLogo[];
}

const MAX_LOGO_BYTES = 1024 * 1024;
const MAX_TEXT = 5000;
const MAX_TERMS = 30000;
const MAX_INVOICE_FOOTER = 2000;
const textareaClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden md:text-sm';

interface EditProps {
    company: CompanyData | null;
    mentions: string;
    legalForms: Option[];
    underlyingForms: Option[];
    vatRegimes: Option[];
    vatExemptionNotice: string;
    /** The first free quote prefix (a new company), or the company's own. */
    nextPrefix: string;
    /** the establishments (one SIRET per site) of the company */
    establishments: Establishment[];
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: React.ReactNode }) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

export default function EditCompany({
    company,
    mentions,
    legalForms,
    underlyingForms,
    vatRegimes,
    vatExemptionNotice,
    nextPrefix,
    establishments,
}: EditProps) {
    const { data, setData, post, put, processing, errors } = useForm<CompanyForm>({
        name: company?.name ?? '',
        legal_form: company?.legal_form ?? 'autre',
        scop_underlying_form: company?.scop_underlying_form ?? '',
        capital_amount: company?.capital_amount ?? '',
        capital_variable: company?.capital_variable ?? false,
        siret: company?.siret ?? '',
        rcs_city: company?.rcs_city ?? '',
        vat_number: company?.vat_number ?? '',
        vat_regime: company?.vat_regime ?? 'subject',
        nda_number: company?.nda_number ?? '',
        training_director: company?.training_director ?? '',
        address_line1: company?.address_line1 ?? '',
        address_line2: company?.address_line2 ?? '',
        address_postal_code: company?.address_postal_code ?? '',
        address_city: company?.address_city ?? '',
        address_country: company?.address_country ?? 'FR',
        email: company?.email ?? '',
        phone: company?.phone ?? '',
        is_default: company?.is_default ?? false,
        quote_prefix: company?.quote_prefix ?? nextPrefix,
        quote_validity_days: String(company?.quote_validity_days ?? 30),
        quote_terms: company?.quote_terms ?? '',
        quote_footer: company?.quote_footer ?? '',
        quote_from_address: company?.quote_from_address ?? '',
        invoice_prefix: company?.invoice_prefix ?? 'F',
        credit_note_prefix: company?.credit_note_prefix ?? 'AV',
        payment_terms_days: String(company?.payment_terms_days ?? 30),
        invoice_footer: company?.invoice_footer ?? '',
        bank_name: company?.bank_name ?? '',
        iban: company?.iban ? company.iban.replace(/(.{4})/g, '$1 ').trim() : '',
        bic: company?.bic ?? '',
    });

    const [logoError, setLogoError] = useState<string | undefined>();
    const [logoSaving, setLogoSaving] = useState(false);

    const uploadLogo = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file || !company) return;
        setLogoError(undefined);
        if (file.size > MAX_LOGO_BYTES) {
            setLogoError('Le logo ne doit pas dépasser 1 Mo.');
            return;
        }
        setLogoSaving(true);
        router.post(
            route('admin.companies.logo.store', company.id),
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (errs) => setLogoError(errs.logo ?? 'Le logo n’a pas pu être enregistré.'),
                onFinish: () => setLogoSaving(false),
            },
        );
    };

    const removeLogo = () => {
        if (!company || !window.confirm('Supprimer le logo ? Il n’apparaîtra plus sur les devis.')) return;
        router.delete(route('admin.companies.logo.destroy', company.id), { preserveScroll: true, preserveState: true });
    };

    const [signatureError, setSignatureError] = useState<string | undefined>();
    const [signatureSaving, setSignatureSaving] = useState(false);

    const uploadSignature = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file || !company) return;
        setSignatureError(undefined);
        if (file.size > MAX_LOGO_BYTES) {
            setSignatureError('La signature ne doit pas dépasser 1 Mo.');
            return;
        }
        setSignatureSaving(true);
        router.post(
            route('admin.companies.signature.store', company.id),
            { signature: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (errs) => setSignatureError(errs.signature ?? 'La signature n’a pas pu être enregistrée.'),
                onFinish: () => setSignatureSaving(false),
            },
        );
    };

    const removeSignature = () => {
        if (!company || !window.confirm('Supprimer la signature ? Elle n’apparaîtra plus sur les conventions et contrats émis ensuite.')) return;
        router.delete(route('admin.companies.signature.destroy', company.id), { preserveScroll: true, preserveState: true });
    };

    const [preview, setPreview] = useState(mentions);
    const isCooperative = data.legal_form === 'scop' || data.legal_form === 'scic';
    const alreadyDefault = company?.is_default ?? false;

    // Live preview: the server builds the line (single source of truth).
    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(route('admin.companies.preview'), {
                method: 'POST',
                signal: controller.signal,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({
                    name: data.name,
                    legal_form: data.legal_form,
                    scop_underlying_form: isCooperative ? data.scop_underlying_form : null,
                    capital_amount: data.capital_amount,
                    capital_variable: data.capital_variable,
                    siret: data.siret,
                    rcs_city: data.rcs_city,
                }),
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((json) => json && setPreview(json.mentions))
                .catch(() => undefined);
        }, 300);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [data.name, data.legal_form, data.scop_underlying_form, data.capital_amount, data.capital_variable, data.siret, data.rcs_city, isCooperative]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (company) {
            put(route('admin.companies.update', company.id));
        } else {
            post(route('admin.companies.store'));
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sociétés', href: '/admin/companies' },
        { title: company ? company.name : 'Nouvelle société', href: '#' },
    ];

    const text = (key: keyof CompanyForm) => ({
        id: key,
        value: data[key] as string,
        onChange: (e: React.ChangeEvent<HTMLInputElement>) => setData(key, e.target.value as never),
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={company ? 'Modifier la société' : 'Nouvelle société'} />

            <div className="max-w-3xl p-4">
                <Heading
                    title={company ? 'Modifier la société' : 'Nouvelle société'}
                    description="Identité juridique utilisée sur vos devis et factures."
                />

                <div className="bg-muted/50 mb-6 rounded-xl border p-4" aria-live="polite">
                    <p className="text-muted-foreground mb-1 text-xs font-medium uppercase">Mentions légales</p>
                    <p className="text-sm">{preview || '-'}</p>
                    {data.vat_regime === 'exempt' && <p className="mt-1 text-sm">{vatExemptionNotice}</p>}
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <Field id="name" label="Raison sociale" error={errors.name}>
                        <Input {...text('name')} required />
                    </Field>

                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="legal_form" label="Forme juridique" error={errors.legal_form}>
                            <Select value={data.legal_form} onValueChange={(value) => setData('legal_form', value)}>
                                <SelectTrigger id="legal_form">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {legalForms.map((form) => (
                                        <SelectItem key={form.value} value={form.value}>
                                            {form.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        {isCooperative && (
                            <Field id="scop_underlying_form" label="Forme sous-jacente" error={errors.scop_underlying_form}>
                                <Select value={data.scop_underlying_form} onValueChange={(value) => setData('scop_underlying_form', value)}>
                                    <SelectTrigger id="scop_underlying_form">
                                        <SelectValue placeholder="SARL, SA ou SAS" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {underlyingForms.map((form) => (
                                            <SelectItem key={form.value} value={form.value}>
                                                {form.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                        )}
                    </div>

                    <div className="grid items-end gap-6 sm:grid-cols-2">
                        <Field id="capital_amount" label="Capital (€)" error={errors.capital_amount}>
                            <Input {...text('capital_amount')} inputMode="decimal" />
                        </Field>
                        <div className="flex items-center gap-2 pb-2">
                            <Checkbox
                                id="capital_variable"
                                checked={data.capital_variable}
                                onCheckedChange={(checked) => setData('capital_variable', checked === true)}
                            />
                            <Label htmlFor="capital_variable">Capital variable</Label>
                        </div>
                    </div>

                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="siret" label="SIRET" error={errors.siret}>
                            <Input {...text('siret')} inputMode="numeric" required />
                        </Field>
                        <Field id="rcs_city" label="Ville du RCS" error={errors.rcs_city}>
                            <Input {...text('rcs_city')} />
                        </Field>
                    </div>

                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="vat_regime" label="Régime de TVA" error={errors.vat_regime}>
                            <Select value={data.vat_regime} onValueChange={(value) => setData('vat_regime', value)}>
                                <SelectTrigger id="vat_regime">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {vatRegimes.map((regime) => (
                                        <SelectItem key={regime.value} value={regime.value}>
                                            {regime.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id="vat_number" label="N° de TVA intracommunautaire" error={errors.vat_number}>
                            <Input {...text('vat_number')} placeholder="FR12345678901" />
                        </Field>
                    </div>

                    <Field id="nda_number" label="N° de déclaration d'activité (NDA)" error={errors.nda_number}>
                        <Input {...text('nda_number')} />
                    </Field>

                    <Field id="training_director" label="Direction du centre de formation (prénom et nom)" error={errors.training_director}>
                        <Input {...text('training_director')} />
                        <p className="text-muted-foreground text-xs">Imprimé au verso de la carte d'étudiant des métiers.</p>
                    </Field>

                    <Field id="address_line1" label="Adresse" error={errors.address_line1}>
                        <Input {...text('address_line1')} />
                    </Field>
                    <Field id="address_line2" label="Complément d'adresse" error={errors.address_line2}>
                        <Input {...text('address_line2')} />
                    </Field>
                    <div className="grid gap-6 sm:grid-cols-3">
                        <Field id="address_postal_code" label="Code postal" error={errors.address_postal_code}>
                            <Input {...text('address_postal_code')} />
                        </Field>
                        <Field id="address_city" label="Ville" error={errors.address_city}>
                            <Input {...text('address_city')} />
                        </Field>
                        <Field id="address_country" label="Pays (code ISO)" error={errors.address_country}>
                            <Input {...text('address_country')} maxLength={2} />
                        </Field>
                    </div>

                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="email" label="Adresse e-mail" error={errors.email}>
                            <Input {...text('email')} type="email" />
                        </Field>
                        <Field id="phone" label="Téléphone" error={errors.phone}>
                            <Input {...text('phone')} type="tel" />
                        </Field>
                    </div>

                    <fieldset className="space-y-6 rounded-xl border p-4">
                        <legend className="px-1 text-sm font-semibold">Devis</legend>

                        <div className="grid gap-2">
                            <Label htmlFor="logo">Logo</Label>
                            {company ? (
                                <div className="flex flex-wrap items-center gap-4">
                                    {company.logo ? (
                                        <img src={company.logo} alt="Logo actuel" className="h-16 max-w-48 rounded border object-contain p-1" />
                                    ) : (
                                        <span className="text-muted-foreground text-sm">Aucun logo</span>
                                    )}
                                    <Input
                                        id="logo"
                                        type="file"
                                        accept="image/png,image/jpeg"
                                        onChange={uploadLogo}
                                        disabled={logoSaving}
                                        className="max-w-xs"
                                        aria-describedby="logo-help"
                                    />
                                    {company.logo && (
                                        <Button type="button" variant="outline" onClick={removeLogo}>
                                            Supprimer le logo
                                        </Button>
                                    )}
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-sm">Enregistrez d’abord la société pour ajouter un logo.</p>
                            )}
                            <p id="logo-help" className="text-muted-foreground text-xs">
                                PNG ou JPEG, 1 Mo au maximum.
                            </p>
                            <InputError message={logoError} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="signature">Signature et cachet</Label>
                            {company ? (
                                <div className="flex flex-wrap items-center gap-4">
                                    {company.signature ? (
                                        <img
                                            src={company.signature}
                                            alt="Signature actuelle"
                                            className="h-16 max-w-48 rounded border object-contain p-1"
                                        />
                                    ) : (
                                        <span className="text-muted-foreground text-sm">Aucune signature</span>
                                    )}
                                    <Input
                                        id="signature"
                                        type="file"
                                        accept="image/png,image/jpeg"
                                        onChange={uploadSignature}
                                        disabled={signatureSaving}
                                        className="max-w-xs"
                                        aria-describedby="signature-help"
                                    />
                                    {company.signature && (
                                        <Button type="button" variant="outline" onClick={removeSignature}>
                                            Supprimer la signature
                                        </Button>
                                    )}
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-sm">Enregistrez d’abord la société pour ajouter une signature.</p>
                            )}
                            <p id="signature-help" className="text-muted-foreground text-xs">
                                Image de la signature et du cachet, apposée sur les conventions et contrats émis. PNG ou JPEG, 1 Mo au maximum.
                            </p>
                            <InputError message={signatureError} />
                        </div>

                        {company ? (
                            <PartnerLogosField companyId={company.id} logos={company.partner_logos} />
                        ) : (
                            <p className="text-muted-foreground text-sm">Enregistrez d’abord la société pour ajouter des logos partenaires.</p>
                        )}

                        {company ? (
                            <EstablishmentsField companyId={company.id} establishments={establishments} />
                        ) : (
                            <p className="text-muted-foreground text-sm">Enregistrez d’abord la société pour ajouter des établissements.</p>
                        )}

                        <div className="grid gap-6 sm:grid-cols-2">
                            <Field id="quote_prefix" label="Préfixe de numérotation" error={errors.quote_prefix}>
                                <Input
                                    {...text('quote_prefix')}
                                    onChange={(e) => setData('quote_prefix', e.target.value.toUpperCase())}
                                    maxLength={10}
                                    required
                                    aria-describedby="quote_prefix-help"
                                />
                                <p id="quote_prefix-help" className="text-muted-foreground text-xs">
                                    Lettres majuscules et chiffres. Exemple de numéro :{' '}
                                    {(data.quote_prefix || 'DEV') + '-' + new Date().getFullYear() + '-0001'}
                                </p>
                            </Field>
                            <Field id="quote_validity_days" label="Durée de validité (jours)" error={errors.quote_validity_days}>
                                <Input {...text('quote_validity_days')} type="number" min={1} max={365} required />
                            </Field>
                        </div>

                        <Field id="quote_from_address" label="E-mail d’expédition des devis" error={errors.quote_from_address}>
                            <Input
                                {...text('quote_from_address')}
                                type="email"
                                maxLength={255}
                                placeholder="commercial@exemple.fr"
                                aria-describedby="quote_from_address-help"
                            />
                            <p id="quote_from_address-help" className="text-muted-foreground text-xs">
                                Facultatif : vide, les devis partent de l’adresse du connecteur d’envoi. Votre messagerie doit autoriser le compte du
                                connecteur à envoyer depuis cette adresse.
                            </p>
                        </Field>

                        <Field id="quote_terms" label="Conditions générales" error={errors.quote_terms}>
                            <textarea
                                id="quote_terms"
                                value={data.quote_terms}
                                onChange={(e) => setData('quote_terms', e.target.value)}
                                maxLength={MAX_TERMS}
                                rows={16}
                                className={textareaClass}
                            />
                        </Field>

                        <Field id="quote_footer" label="Pied de page" error={errors.quote_footer}>
                            <textarea
                                id="quote_footer"
                                value={data.quote_footer}
                                onChange={(e) => setData('quote_footer', e.target.value)}
                                maxLength={MAX_TEXT}
                                rows={3}
                                className={textareaClass}
                            />
                        </Field>
                    </fieldset>

                    <fieldset className="space-y-6 rounded-xl border p-4">
                        <legend className="px-1 text-sm font-semibold">Factures</legend>

                        <div className="grid gap-6 sm:grid-cols-3">
                            <Field id="invoice_prefix" label="Préfixe des factures" error={errors.invoice_prefix}>
                                <Input
                                    {...text('invoice_prefix')}
                                    onChange={(e) => setData('invoice_prefix', e.target.value.toUpperCase())}
                                    maxLength={10}
                                    required
                                    aria-describedby="invoice_prefix-help"
                                />
                                <p id="invoice_prefix-help" className="text-muted-foreground text-xs">
                                    Exemple : {(data.invoice_prefix || 'F') + '-' + new Date().getFullYear() + '-00001'}
                                </p>
                            </Field>
                            <Field id="credit_note_prefix" label="Préfixe des avoirs" error={errors.credit_note_prefix}>
                                <Input
                                    {...text('credit_note_prefix')}
                                    onChange={(e) => setData('credit_note_prefix', e.target.value.toUpperCase())}
                                    maxLength={10}
                                    required
                                />
                            </Field>
                            <Field id="payment_terms_days" label="Délai de paiement (jours)" error={errors.payment_terms_days}>
                                <Input {...text('payment_terms_days')} type="number" min={0} max={60} required />
                            </Field>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field id="bank_name" label="Banque" error={errors.bank_name}>
                                <Input {...text('bank_name')} maxLength={100} placeholder="Crédit Coopératif" />
                            </Field>
                            <Field id="iban" label="IBAN" error={errors.iban}>
                                <Input {...text('iban')} maxLength={42} placeholder="FR76 3000 6000 0112 3456 7890 189" autoComplete="off" />
                            </Field>
                            <Field id="bic" label="BIC" error={errors.bic}>
                                <Input
                                    {...text('bic')}
                                    onChange={(e) => setData('bic', e.target.value.toUpperCase())}
                                    maxLength={11}
                                    placeholder="BNPAFRPP"
                                    autoComplete="off"
                                />
                            </Field>
                        </div>
                        <p className="text-muted-foreground -mt-2 text-xs">
                            Imprimés sur chaque facture (« Règlement par virement »), jamais sur un avoir.
                        </p>

                        <Field id="invoice_footer" label="Mentions de pied de facture" error={errors.invoice_footer}>
                            <textarea
                                id="invoice_footer"
                                value={data.invoice_footer}
                                onChange={(e) => setData('invoice_footer', e.target.value)}
                                maxLength={MAX_INVOICE_FOOTER}
                                rows={3}
                                className={textareaClass}
                                aria-describedby="invoice_footer-help"
                            />
                            <p id="invoice_footer-help" className="text-muted-foreground text-xs">
                                Mentions libres en plus (les pénalités, l'indemnité de 40 € et les coordonnées bancaires ci-dessus sont déjà
                                imprimées).
                            </p>
                        </Field>
                    </fieldset>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="is_default"
                            checked={data.is_default || alreadyDefault}
                            disabled={alreadyDefault}
                            onCheckedChange={(checked) => setData('is_default', checked === true)}
                        />
                        <Label htmlFor="is_default">
                            Société par défaut
                            {alreadyDefault && <span className="text-muted-foreground"> (choisissez une autre société pour changer)</span>}
                        </Label>
                    </div>

                    <div className="flex items-center gap-4">
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Enregistrer
                        </Button>
                        <Link href={route('admin.companies.index')} className="text-muted-foreground text-sm underline-offset-4 hover:underline">
                            Annuler
                        </Link>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
