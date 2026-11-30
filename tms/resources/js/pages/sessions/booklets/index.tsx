import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    dossier_id: string;
    person_id: string;
    trainee: string;
    training: string | null;
    parts: { centre: boolean; company: boolean; placement: boolean };
    pending: number;
}

interface Props {
    rows: Row[];
    total: number;
    q: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Livrets', href: '/livrets' }];

const PARTS: { key: keyof Row['parts']; label: string }[] = [
    { key: 'centre', label: 'Centre' },
    { key: 'company', label: 'Entreprise' },
    { key: 'placement', label: 'Stage' },
];

export default function BookletsIndex({ rows, total, q }: Props) {
    const [search, setSearch] = useState(q);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Livrets" />
            <div className="flex flex-col gap-6 p-4">
                <Heading title="Livrets" description="Les stagiaires dont vous suivez le livret : pages du centre, visas et grille de compétences." />
                <form
                    className="max-w-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(route('sessions.booklets.index'), search ? { q: search } : {}, { preserveState: true, replace: true });
                    }}
                >
                    <Input
                        aria-label="Rechercher un stagiaire"
                        placeholder="Rechercher un stagiaire…"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </form>

                {rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun livret à suivre.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Stagiaire</th>
                                    <th className="px-3 py-2 font-medium">Formation</th>
                                    <th className="px-3 py-2 font-medium">Parties</th>
                                    <th className="px-3 py-2 font-medium">Pages du centre à viser</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={`${r.dossier_id}-${r.person_id}`} className="border-t">
                                        <td className="px-3 py-2 font-medium">
                                            <Link href={route('sessions.booklets.show', [r.dossier_id, r.person_id])} className="hover:underline">
                                                {r.trainee}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-2">{r.training ?? '-'}</td>
                                        <td className="px-3 py-2">
                                            <div className="flex flex-wrap gap-1">
                                                {PARTS.filter((p) => r.parts[p.key]).map((p) => (
                                                    <Badge key={p.key} variant="secondary">
                                                        {p.label}
                                                    </Badge>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2">
                                            {r.pending > 0 ? (
                                                <Badge variant="destructive">{r.pending}</Badge>
                                            ) : (
                                                <span className="text-muted-foreground">Aucune</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {total > rows.length && <p className="text-muted-foreground text-sm">{total} livrets au total : affinez la recherche.</p>}
            </div>
        </AppLayout>
    );
}
