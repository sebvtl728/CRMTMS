import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface Row {
    id: string;
    name: string;
    is_default: boolean;
    archived: boolean;
    parts_count: number;
    formations: string[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Modèles de livret', href: '/livrets/modeles' }];

/** Formation › Modèles de livret: one template per training at most, the default one for the others. */
export default function BookletTemplatesIndex({ templates }: { templates: Row[] }) {
    const act = (name: string, id: string) => router.post(route(`sessions.booklet-templates.${name}`, id), {}, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Modèles de livret" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Modèles de livret"
                        description="Le contenu du livret d'apprentissage de chaque formation. Une formation sans modèle utilise le modèle par défaut."
                    />
                    <Button asChild>
                        <Link href={route('sessions.booklet-templates.create')}>Nouveau modèle</Link>
                    </Button>
                </div>
                <ul className="grid gap-3">
                    {templates.map((t) => (
                        <li key={t.id} className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4">
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={route('sessions.booklet-templates.edit', t.id)}
                                        className="text-primary font-semibold hover:underline"
                                    >
                                        {t.name}
                                    </Link>
                                    {t.is_default && <Badge variant="secondary">Par défaut</Badge>}
                                    {t.archived && <Badge variant="outline">Archivé</Badge>}
                                </div>
                                <p className="text-muted-foreground text-sm">
                                    {t.parts_count} partie{t.parts_count > 1 ? 's' : ''} ·{' '}
                                    {t.is_default
                                        ? 'Formations sans modèle'
                                        : t.formations.length === 0
                                          ? 'Aucune formation'
                                          : t.formations.join(', ')}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline" size="sm">
                                    <a href={route('sessions.booklet-templates.preview', t.id)} target="_blank" rel="noreferrer">
                                        Aperçu PDF
                                    </a>
                                </Button>
                                <Button variant="outline" size="sm" onClick={() => act('duplicate', t.id)}>
                                    Dupliquer
                                </Button>
                                {!t.is_default && (
                                    <Button variant="ghost" size="sm" onClick={() => act(t.archived ? 'restore' : 'archive', t.id)}>
                                        {t.archived ? 'Reprendre' : 'Archiver'}
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
