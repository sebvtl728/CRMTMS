import Heading from '@/components/heading';
import { Choice, Field, LongText, type Option } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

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
}

interface Options {
    types: Option[];
    buyers: Option[];
    das: Option[];
    billing_modes: Option[];
    users: Option[];
}

/** Marchés publics › creating or editing a commitment (its lots are kept on its page). */
export default function CommitmentForm({ commitment, options }: { commitment: Commitment | null; options: Options }) {
    const form = useForm({
        type_id: commitment?.type_id ?? options.types[0]?.value ?? '',
        buyer_organisation_id: commitment?.buyer_organisation_id ?? '',
        reference: commitment?.reference ?? '',
        title: commitment?.title ?? '',
        das_id: commitment?.das_id ?? '',
        starts_on: commitment?.starts_on ?? '',
        ends_on: commitment?.ends_on ?? '',
        max_amount: commitment?.max_amount_input ?? '',
        billing_mode_id: commitment?.billing_mode_id ?? '',
        responsible_user_id: commitment?.responsible_user_id ?? '',
        notes: commitment?.notes ?? '',
    });
    const title = commitment ? 'Modifier l’engagement' : 'Nouvel engagement';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Marchés publics', href: '/marches' },
        { title, href: commitment ? `/marches/${commitment.id}/edit` : '/marches/create' },
    ];
    const submit = () => (commitment ? form.put(`/marches/${commitment.id}`) : form.post('/marches'));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="grid max-w-3xl gap-4 p-4">
                <Heading title={title} description="L’acheteur est un financeur de l’annuaire. Un engagement commence avec un « Lot unique »." />
                <div className="grid gap-3 sm:grid-cols-2">
                    <Choice
                        id="type_id"
                        label="Type"
                        value={form.data.type_id}
                        options={options.types}
                        onChange={(v) => form.setData('type_id', v)}
                        error={form.errors.type_id}
                    />
                    <Choice
                        id="buyer_organisation_id"
                        label="Acheteur"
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
                </div>
                <Field
                    id="title"
                    label="Intitulé"
                    value={form.data.title}
                    maxLength={200}
                    onChange={(v) => form.setData('title', v)}
                    error={form.errors.title}
                />
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field
                        id="starts_on"
                        label="Début"
                        type="date"
                        value={form.data.starts_on}
                        onChange={(v) => form.setData('starts_on', v)}
                        error={form.errors.starts_on}
                    />
                    <Field
                        id="ends_on"
                        label="Fin"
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
                    <Choice
                        id="responsible_user_id"
                        label="Responsable"
                        value={form.data.responsible_user_id}
                        options={options.users}
                        none="Aucun"
                        onChange={(v) => form.setData('responsible_user_id', v)}
                        error={form.errors.responsible_user_id}
                    />
                </div>
                <LongText id="notes" label="Notes" value={form.data.notes} onChange={(v) => form.setData('notes', v)} error={form.errors.notes} />
                <div className="flex gap-2">
                    <Button onClick={submit} disabled={form.processing}>
                        Enregistrer
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={commitment ? `/marches/${commitment.id}` : '/marches'}>Annuler</Link>
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
