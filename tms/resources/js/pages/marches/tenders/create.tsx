import Heading from '@/components/heading';
import { Choice, Field, LongText, type Option } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Options {
    buyers: Option[];
    das: Option[];
    users: Option[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Opportunités', href: '/crm/opportunities' },
    { title: 'Nouvel appel d’offres', href: '/marches/tenders/create' },
];

/** CRM › « Nouvel appel d'offres »: an opportunity of the buyer at « Veille », with its consultation. */
export default function TenderCreate({ options }: { options: Options }) {
    const form = useForm({
        title: '',
        buyer_organisation_id: '',
        das_id: '',
        responsible_user_id: '',
        consultation_ref: '',
        subject: '',
        platform_url: '',
        deadline_at: '',
        answer_expected_on: '',
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nouvel appel d’offres" />
            <div className="grid max-w-3xl gap-4 p-4">
                <Heading
                    title="Nouvel appel d’offres"
                    description="L’acheteur est un financeur de l’annuaire. L’appel d’offres commence à l’étape « Veille »."
                />
                <Field
                    id="title"
                    label="Intitulé"
                    value={form.data.title}
                    maxLength={200}
                    onChange={(v) => form.setData('title', v)}
                    error={form.errors.title}
                />
                <div className="grid gap-3 sm:grid-cols-2">
                    <Choice
                        id="buyer_organisation_id"
                        label="Acheteur"
                        value={form.data.buyer_organisation_id}
                        options={options.buyers}
                        none="Choisir un financeur"
                        onChange={(v) => form.setData('buyer_organisation_id', v)}
                        error={form.errors.buyer_organisation_id}
                    />
                    <Choice
                        id="das_id"
                        label="DAS"
                        value={form.data.das_id}
                        options={options.das}
                        none="Choisir un DAS"
                        onChange={(v) => form.setData('das_id', v)}
                        error={form.errors.das_id}
                    />
                    <Choice
                        id="responsible_user_id"
                        label="Responsable"
                        value={form.data.responsible_user_id}
                        options={options.users}
                        none="Moi"
                        onChange={(v) => form.setData('responsible_user_id', v)}
                        error={form.errors.responsible_user_id}
                    />
                    <Field
                        id="consultation_ref"
                        label="Référence de la consultation"
                        value={form.data.consultation_ref}
                        maxLength={100}
                        onChange={(v) => form.setData('consultation_ref', v)}
                        error={form.errors.consultation_ref}
                    />
                    <Field
                        id="deadline_at"
                        label="Date limite de dépôt (heure de Paris)"
                        type="datetime-local"
                        value={form.data.deadline_at}
                        onChange={(v) => form.setData('deadline_at', v)}
                        error={form.errors.deadline_at}
                    />
                    <Field
                        id="answer_expected_on"
                        label="Réponse attendue le"
                        type="date"
                        value={form.data.answer_expected_on}
                        onChange={(v) => form.setData('answer_expected_on', v)}
                        error={form.errors.answer_expected_on}
                    />
                </div>
                <Field
                    id="platform_url"
                    label="Adresse de la plateforme"
                    value={form.data.platform_url}
                    maxLength={500}
                    onChange={(v) => form.setData('platform_url', v)}
                    error={form.errors.platform_url}
                />
                <LongText
                    id="subject"
                    label="Objet"
                    value={form.data.subject}
                    onChange={(v) => form.setData('subject', v)}
                    error={form.errors.subject}
                />
                <div className="flex gap-2">
                    <Button onClick={() => form.post('/marches/tenders')} disabled={form.processing}>
                        Enregistrer
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href="/crm/opportunities">Annuler</Link>
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
