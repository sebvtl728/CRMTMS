import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/crm';
import { Link, router } from '@inertiajs/react';
import { History } from 'lucide-react';

export interface OnlineTestVersionRow {
    id: string;
    number: number;
    published_at: string | null;
    published_by: string | null;
    questions: number;
    total_points: number;
    time_limit_minutes: number | null;
    attempts: number;
    current: boolean;
}

/** Publishes the content of an older version again, as a new version, after a confirmation. */
export function restoreVersion(testId: string, versionId: string, number: number, dirty = false) {
    const warning = `Rétablir la version ${number} ? Son contenu sera publié en nouvelle version et remplacera le brouillon${
        dirty ? ' (vos modifications non enregistrées seront perdues)' : ''
    }. Les versions déjà passées par des candidats restent conservées.`;
    if (window.confirm(warning)) router.post(`/admissions/online-tests/${testId}/versions/${versionId}/restore`);
}

/** « Versions » of an online test: each publication, who and when, its questions and its candidates. */
export function OnlineTestVersions({
    testId,
    versions,
    canRestore,
    dirty,
}: {
    testId: string;
    versions: OnlineTestVersionRow[];
    canRestore: boolean;
    dirty: boolean;
}) {
    if (versions.length === 0) return null;

    return (
        <section aria-label="Versions publiées" className="grid gap-3 rounded-xl border p-4">
            <div>
                <h2 className="flex items-center gap-2 text-base font-semibold">
                    <History className="h-4 w-4" />
                    Versions publiées
                </h2>
                <p className="text-muted-foreground text-sm">
                    Chaque publication est conservée telle quelle : un candidat reste lié à la version qu’il a passée. Rétablir une version la publie
                    à nouveau, sous un nouveau numéro.
                </p>
            </div>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left">
                        <tr>
                            <th className="py-2 pr-3 font-medium">Version</th>
                            <th className="py-2 pr-3 font-medium">Publiée le</th>
                            <th className="py-2 pr-3 font-medium">Par</th>
                            <th className="py-2 pr-3 text-right font-medium">Questions</th>
                            <th className="py-2 pr-3 text-right font-medium">Points</th>
                            <th className="py-2 pr-3 text-right font-medium">Candidats</th>
                            <th className="py-2" />
                        </tr>
                    </thead>
                    <tbody>
                        {versions.map((v) => (
                            <tr key={v.id} className="border-t">
                                <td className="py-2 pr-3">
                                    Version {v.number}
                                    {v.current && <span className="text-muted-foreground"> · proposée aux candidats</span>}
                                </td>
                                <td className="py-2 pr-3">{formatDateTime(v.published_at)}</td>
                                <td className="py-2 pr-3">{v.published_by ?? '—'}</td>
                                <td className="py-2 pr-3 text-right">{v.questions}</td>
                                <td className="py-2 pr-3 text-right">{v.total_points}</td>
                                <td className="py-2 pr-3 text-right">{v.attempts}</td>
                                <td className="py-2 text-right whitespace-nowrap">
                                    <Button asChild size="sm" variant="ghost">
                                        <Link href={`/admissions/online-tests/${testId}/versions/${v.id}`}>Consulter</Link>
                                    </Button>
                                    {canRestore && !v.current && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => restoreVersion(testId, v.id, v.number, dirty)}
                                        >
                                            Rétablir
                                        </Button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
