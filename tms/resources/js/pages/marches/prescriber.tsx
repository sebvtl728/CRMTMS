import Heading from '@/components/heading';
import { Choice, Field, type Option } from '@/components/qualite/register-fields';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEvent } from 'react';

interface Code {
    prescriber_type_id: string;
    department: string | null;
    region_key: string | null;
}

/** « Code prescripteur Région » of an organisation (export plateforme Région). */
export default function RegionPrescriber({
    organisation,
    code,
    proposed_department,
    types,
}: {
    organisation: { id: string; label: string };
    code: Code | null;
    proposed_department: string | null;
    types: Option[];
}) {
    const form = useForm({
        prescriber_type_id: code?.prescriber_type_id ?? '',
        department: code?.department ?? proposed_department ?? '',
        region_key: code?.region_key ?? '',
    });
    const back = `/crm/organisations/${organisation.id}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: organisation.label, href: back },
        { title: 'Code prescripteur Région', href: `/marches/prescribers/${organisation.id}` },
    ];
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/marches/prescribers/${organisation.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Code prescripteur Région" />
            <div className="flex max-w-2xl flex-col gap-6 p-4">
                <Heading
                    title="Code prescripteur Région"
                    description={`${organisation.label} : type, département et clé écrits dans le fichier d’import des stagiaires de la Région.`}
                />
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <Choice
                        id="prescriber_type_id"
                        label="Type de prescripteur"
                        value={form.data.prescriber_type_id}
                        options={types}
                        none="Choisir"
                        onChange={(v) => form.setData('prescriber_type_id', v)}
                        error={form.errors.prescriber_type_id}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="department"
                            label="Département"
                            value={form.data.department}
                            maxLength={2}
                            onChange={(v) => form.setData('department', v)}
                            error={form.errors.department}
                        />
                        <Field
                            id="region_key"
                            label="Clé Région"
                            value={form.data.region_key}
                            maxLength={20}
                            onChange={(v) => form.setData('region_key', v)}
                            error={form.errors.region_key}
                        />
                    </div>
                    <p className="text-muted-foreground text-sm">
                        La liste des prescripteurs de la Région se trouve dans votre compte de l’Extranet.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Enregistrer
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={back}>Annuler</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
