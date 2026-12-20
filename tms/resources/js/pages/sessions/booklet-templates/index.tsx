import Heading from '@/components/heading';
import { CopyTemplate } from '@/components/sessions/booklet-template-copy';
import TrainingBookletsByDas, { type OverviewGroup } from '@/components/sessions/training-booklets-by-das';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { type Kind } from './create';

interface Row {
    id: string;
    kind: string;
    name: string;
    is_default: boolean;
    archived: boolean;
    parts_count: number;
    das: string[];
    formations: string[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Livrets des formations', href: '/livrets/modeles' }];

/** Whom a template serves, in words. */
function servedBy(t: Row): string {
    if (t.is_default) return 'Formations sans modèle, ni le leur ni celui de leur DAS';
    const served = [...t.das.map((d) => `DAS ${d}`), ...t.formations];
    return served.length === 0 ? 'Aucune formation ni DAS' : served.join(', ');
}

/** Formation › Livrets des formations, by kind: the template of a training, of its DAS, or the default one. */
export default function BookletTemplatesIndex({ kinds, templates, by_das }: { kinds: Kind[]; templates: Row[]; by_das: OverviewGroup[] }) {
    const act = (name: string, id: string) => router.post(route(`sessions.booklet-templates.${name}`, id), {}, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Livrets des formations" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Livrets des formations"
                        description="Une formation utilise le livret choisi pour elle, sinon celui de son DAS, sinon le livret par défaut."
                    />
                    <Button asChild>
                        <Link href={route('sessions.booklet-templates.create')}>Nouveau livret</Link>
                    </Button>
                </div>
                <TrainingBookletsByDas groups={by_das} />
                {kinds.map((k) => (
                    <section key={k.value} className="grid gap-3">
                        <div>
                            <h2 className="text-xl font-semibold">{k.label}</h2>
                            <p className="text-muted-foreground text-sm">{k.description}</p>
                        </div>
                        <ul className="grid gap-3">
                            {templates
                                .filter((t) => t.kind === k.value)
                                .map((t) => (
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
                                                {t.parts_count} partie{t.parts_count > 1 ? 's' : ''} · {servedBy(t)}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button asChild variant="outline" size="sm">
                                                <a href={route('sessions.booklet-templates.preview', t.id)} target="_blank" rel="noreferrer">
                                                    Aperçu PDF
                                                </a>
                                            </Button>
                                            <CopyTemplate id={t.id} kinds={kinds} />
                                            {!t.is_default && (
                                                <Button variant="ghost" size="sm" onClick={() => act(t.archived ? 'restore' : 'archive', t.id)}>
                                                    {t.archived ? 'Reprendre' : 'Archiver'}
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
