import Heading from '@/components/heading';
import { GroupMembersEditor, type GroupMember } from '@/components/marches/group-members';
import { Choice, Field, LongText, type Option } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEvent } from 'react';

interface Commitment {
    id: string;
    type_id: string;
    buyer_organisation_id: string;
    reference: string | null;
    title: string;
    das_id: string | null;
    starts_on: string;
    ends_on: string;
    max_amount_input: string | null;
    billing_mode_id: string | null;
    responsible_user_id: string | null;
    notes: string | null;
    own_role_id: string | null;
    members: GroupMember[];
    region_export: boolean;
}

/** The fields taken from a won appel d'offres (?tender=). */
interface Prefill {
    tender_id: string;
    buyer_organisation_id: string | null;
    reference: string | null;
    title: string;
    das_id: string | null;
    responsible_user_id: string | null;
    max_amount_input: string | null;
    own_role_id: string | null;
    members: GroupMember[];
    lots: { number: string; title: string }[];
}

interface Options {
    types: Option[];
    buyers: Option[];
    das: Option[];
    billing_modes: Option[];
    users: Option[];
    roles: Option[];
    pricing_units: Option[];
}

/** Marchés publics › creating or editing a commitment (its lots are kept on its page). */
export default function CommitmentForm({
    commitment,
    prefill,
    options,
}: {
    commitment: Commitment | null;
    prefill?: Prefill | null;
    options: Options;
}) {
    const source = commitment ?? prefill ?? null;
    const form = useForm({
        type_id: commitment?.type_id ?? options.types[0]?.value ?? '',
        buyer_organisation_id: source?.buyer_organisation_id ?? '',
        reference: source?.reference ?? '',
        title: source?.title ?? '',
        das_id: source?.das_id ?? '',
        starts_on: commitment?.starts_on ?? '',
        ends_on: commitment?.ends_on ?? '',
        max_amount: source?.max_amount_input ?? '',
        billing_mode_id: commitment?.billing_mode_id ?? '',
        responsible_user_id: source?.responsible_user_id ?? '',
        notes: commitment?.notes ?? '',
        own_role_id: source?.own_role_id ?? '',
        region_export: commitment?.region_export ?? false,
        members: source?.members ?? ([] as GroupMember[]),
        tender_id: prefill?.tender_id ?? '',
        first_lot_number: '1',
        first_lot_title: 'Lot unique',
        first_lot_places: '',
        first_lot_unit_price: '',
        first_lot_hours: '',
        first_lot_pricing_unit_id: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = commitment ? 'Modifier l’engagement' : 'Nouvel engagement';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Marchés publics', href: '/marches' },
        { title, href: commitment ? `/marches/${commitment.id}/edit` : '/marches/create' },
    ];
    const submit = (e: FormEvent) => {
        e.preventDefault();
        // The first lot is read only at the creation without appel d'offres (its won lots otherwise).
        if (commitment) form.put(`/marches/${commitment.id}`);
        else form.post('/marches');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <Heading
                    title={title}
                    description={
                        prefill
                            ? 'Repris de l’appel d’offres gagné : complétez le type et les dates. L’engagement reprend ses lots gagnés.'
                            : 'L’acheteur est un financeur de l’annuaire. Nommez son premier lot ici ; les autres lots se gèrent ensuite sur sa fiche.'
                    }
                />
                <form onSubmit={submit} className="flex flex-col gap-6" noValidate>
                    {errors.tender_id && <p className="text-destructive text-sm">{errors.tender_id}</p>}
                    {prefill && prefill.lots.length > 0 && (
                        <p className="bg-muted rounded-lg p-4 text-sm">
                            <span className="font-semibold">Lots repris : </span>
                            {prefill.lots.map((l) => `n° ${l.number} ${l.title}`).join(' · ')}
                        </p>
                    )}
                    <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                        <legend className="px-2 text-sm font-semibold">Engagement</legend>
                        <div className="md:col-span-2">
                            <Field
                                id="title"
                                label="Intitulé *"
                                value={form.data.title}
                                maxLength={200}
                                onChange={(v) => form.setData('title', v)}
                                error={form.errors.title}
                            />
                        </div>
                        <Choice
                            id="type_id"
                            label="Type *"
                            value={form.data.type_id}
                            options={options.types}
                            onChange={(v) => form.setData('type_id', v)}
                            error={form.errors.type_id}
                        />
                        <Choice
                            id="buyer_organisation_id"
                            label="Acheteur *"
                            value={form.data.buyer_organisation_id}
                            options={options.buyers}
                            none="Choisir un financeur"
                            onChange={(v) => form.setData('buyer_organisation_id', v)}
                            error={form.errors.buyer_organisation_id}
                        />
                        <Field
                            id="reference"
                            label="N° de marché ou de convention"
                            value={form.data.reference}
                            maxLength={100}
                            onChange={(v) => form.setData('reference', v)}
                            error={form.errors.reference}
                        />
                        <Choice
                            id="das_id"
                            label="DAS"
                            value={form.data.das_id}
                            options={options.das}
                            none="Aucun"
                            onChange={(v) => form.setData('das_id', v)}
                            error={form.errors.das_id}
                        />
                    </fieldset>

                    {!commitment && !prefill && (
                        <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-[10rem_1fr]">
                            <legend className="px-2 text-sm font-semibold">Premier lot</legend>
                            <Field
                                id="first_lot_number"
                                label="N° du lot *"
                                value={form.data.first_lot_number}
                                maxLength={20}
                                onChange={(v) => form.setData('first_lot_number', v)}
                                error={errors.first_lot_number}
                            />
                            <Field
                                id="first_lot_title"
                                label="Intitulé du lot *"
                                value={form.data.first_lot_title}
                                maxLength={200}
                                onChange={(v) => form.setData('first_lot_title', v)}
                                error={errors.first_lot_title}
                            />
                            <div className="grid gap-4 sm:grid-cols-3 md:col-span-2">
                                <Field
                                    id="first_lot_places"
                                    label="Places achetées"
                                    type="number"
                                    value={form.data.first_lot_places}
                                    onChange={(v) => form.setData('first_lot_places', v)}
                                    error={errors.first_lot_places}
                                />
                                <Field
                                    id="first_lot_unit_price"
                                    label="Prix unitaire HT (€)"
                                    value={form.data.first_lot_unit_price}
                                    onChange={(v) => form.setData('first_lot_unit_price', v)}
                                    error={errors.first_lot_unit_price}
                                />
                                <Field
                                    id="first_lot_hours"
                                    label="Heures achetées"
                                    value={form.data.first_lot_hours}
                                    onChange={(v) => form.setData('first_lot_hours', v)}
                                    error={errors.first_lot_hours}
                                />
                            </div>
                            <div className="md:col-span-2">
                                <Choice
                                    id="first_lot_pricing_unit_id"
                                    label="Unité de prix"
                                    value={form.data.first_lot_pricing_unit_id}
                                    options={options.pricing_units}
                                    none="Non précisée"
                                    onChange={(v) => form.setData('first_lot_pricing_unit_id', v)}
                                    error={errors.first_lot_pricing_unit_id}
                                />
                            </div>
                        </fieldset>
                    )}

                    <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                        <legend className="px-2 text-sm font-semibold">Période et facturation</legend>
                        <Field
                            id="starts_on"
                            label="Début *"
                            type="date"
                            value={form.data.starts_on}
                            onChange={(v) => form.setData('starts_on', v)}
                            error={form.errors.starts_on}
                        />
                        <Field
                            id="ends_on"
                            label="Fin *"
                            type="date"
                            value={form.data.ends_on}
                            onChange={(v) => form.setData('ends_on', v)}
                            error={form.errors.ends_on}
                        />
                        <Field
                            id="max_amount"
                            label="Montant maximum HT (€)"
                            value={form.data.max_amount}
                            onChange={(v) => form.setData('max_amount', v)}
                            error={form.errors.max_amount}
                        />
                        <Choice
                            id="billing_mode_id"
                            label="Mode de facturation"
                            value={form.data.billing_mode_id}
                            options={options.billing_modes}
                            none="Non précisé"
                            onChange={(v) => form.setData('billing_mode_id', v)}
                            error={form.errors.billing_mode_id}
                        />
                    </fieldset>

                    <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                        <legend className="px-2 text-sm font-semibold">Suivi</legend>
                        <Choice
                            id="responsible_user_id"
                            label="Responsable"
                            value={form.data.responsible_user_id}
                            options={options.users}
                            none="Aucun"
                            onChange={(v) => form.setData('responsible_user_id', v)}
                            error={form.errors.responsible_user_id}
                        />
                        <div className="md:col-span-2">
                            <LongText
                                id="notes"
                                label="Notes"
                                value={form.data.notes}
                                onChange={(v) => form.setData('notes', v)}
                                error={form.errors.notes}
                            />
                        </div>
                        <label className="flex items-center gap-2 text-sm md:col-span-2">
                            <Checkbox checked={form.data.region_export} onCheckedChange={(c) => form.setData('region_export', c === true)} />
                            Export plateforme Région (fichier d’import des stagiaires)
                        </label>
                    </fieldset>

                    <fieldset className="grid gap-4 rounded-xl border p-4">
                        <legend className="px-2 text-sm font-semibold">Groupement</legend>
                        <Choice
                            id="own_role_id"
                            label="Rôle de l’organisme"
                            value={form.data.own_role_id}
                            options={options.roles}
                            none="Non précisé"
                            onChange={(v) => form.setData('own_role_id', v)}
                            error={form.errors.own_role_id}
                        />
                        <GroupMembersEditor
                            members={form.data.members}
                            roles={options.roles}
                            onChange={(m) => form.setData('members', m)}
                            errors={errors}
                        />
                    </fieldset>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Enregistrer
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <Link href={commitment ? `/marches/${commitment.id}` : '/marches'}>Annuler</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
