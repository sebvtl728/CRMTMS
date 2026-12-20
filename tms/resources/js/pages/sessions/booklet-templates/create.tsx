import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

export interface Kind {
    value: string;
    label: string;
    description: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Livrets des formations', href: '/livrets/modeles' },
    { title: 'Nouveau modèle', href: '#' },
];

/** A new template starts with whom it is for: its parts, signers and fields depend on it. */
export default function BookletTemplateCreate({ kinds }: { kinds: Kind[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nouveau modèle de livret" />
            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <Heading title="Nouveau modèle de livret" description="Pour qui est ce livret ? Ce choix ne change plus ensuite." />
                <ul className="grid gap-4 sm:grid-cols-2">
                    {kinds.map((k) => (
                        <li key={k.value} className="grid content-start gap-2 rounded-lg border p-4">
                            <Link
                                href={route('sessions.booklet-templates.create', { type: k.value })}
                                className="text-primary text-xl font-semibold hover:underline"
                            >
                                {k.label}
                            </Link>
                            <p className="text-muted-foreground text-sm">{k.description}</p>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
