import { Input } from '@/components/ui/input';
import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useState } from 'react';

export interface OverviewTraining {
    id: string;
    title: string;
    href: string;
    alternance: { name: string; why: string };
    centre: { name: string; why: string; enabled: boolean };
    trainees: number;
    list_href: string;
}

export interface OverviewGroup {
    das: string;
    trainings: OverviewTraining[];
}

/** « Par formation »: the trainings by DAS, folded, one open at a time; the search opens every match. */
export default function TrainingBookletsByDas({ groups }: { groups: OverviewGroup[] }) {
    const [open, setOpen] = useState<string | null>(null);
    const [q, setQ] = useState('');
    const needle = q.trim().toLocaleLowerCase('fr');
    const shown = groups
        .map((g) => ({ ...g, trainings: needle === '' ? g.trainings : g.trainings.filter((t) => t.title.toLocaleLowerCase('fr').includes(needle)) }))
        .filter((g) => g.trainings.length > 0);

    return (
        <section className="grid gap-3" aria-label="Par formation">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="text-xl font-semibold">Par formation</h2>
                    <p className="text-muted-foreground text-sm">
                        Le livret que reçoit chaque formation, et pourquoi. Changez-le depuis la formation.
                    </p>
                </div>
                <Input
                    type="search"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder="Chercher une formation"
                    aria-label="Chercher une formation"
                    className="min-h-11 w-72 max-w-full"
                />
            </div>
            {shown.length === 0 ? <p className="text-muted-foreground text-sm">Aucune formation.</p> : null}
            <ul className="grid gap-2">
                {shown.map((g) => {
                    const expanded = needle !== '' || open === g.das;
                    return (
                        <li key={g.das} className="rounded-lg border">
                            <button
                                type="button"
                                className="flex min-h-11 w-full items-center gap-2 px-4 py-2 text-left"
                                aria-expanded={expanded}
                                onClick={() => setOpen(open === g.das ? null : g.das)}
                            >
                                {expanded ? <ChevronDown className="size-4" /> : <ChevronRight className="size-4" />}
                                <span className="font-semibold">{g.das}</span>
                                <span className="text-muted-foreground text-sm">
                                    {g.trainings.length} formation{g.trainings.length > 1 ? 's' : ''}
                                </span>
                            </button>
                            {expanded ? (
                                <ul className="divide-y border-t">
                                    {g.trainings.map((t) => (
                                        <li key={t.id} className="grid gap-2 px-4 py-3 md:grid-cols-[1fr_1fr_1fr_auto] md:items-center">
                                            <Link href={t.href} className="text-primary hover:underline">
                                                {t.title}
                                            </Link>
                                            <div className="text-sm">
                                                <span className="text-muted-foreground">Alternants : </span>
                                                {t.alternance.name}
                                                <span className="text-muted-foreground block">{t.alternance.why}</span>
                                            </div>
                                            <div className="text-sm">
                                                <span className="text-muted-foreground">Autres stagiaires : </span>
                                                {t.centre.enabled ? (
                                                    <>
                                                        {t.centre.name}
                                                        <span className="text-muted-foreground block">{t.centre.why}</span>
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground">pas de livret</span>
                                                )}
                                            </div>
                                            <Link href={t.list_href} className="text-primary text-sm hover:underline">
                                                {t.trainees} stagiaire{t.trainees > 1 ? 's' : ''}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
