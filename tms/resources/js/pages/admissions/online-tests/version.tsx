import Heading from '@/components/heading';
import { restoreVersion } from '@/components/online-test-versions';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { type Question, QUESTION_TYPES, type TestContent } from '@/types/online-tests';
import { Head, Link } from '@inertiajs/react';

interface VersionProps {
    test: { id: string; title: string };
    version: {
        id: string;
        number: number;
        published_at: string | null;
        time_limit_minutes: number | null;
        total_points: number;
        content: TestContent;
        current: boolean;
    };
}

function answerText(q: Question): string | null {
    if (q.answer === null || q.answer === undefined || q.answer === '') return null;
    if (typeof q.answer === 'boolean') return q.type === 'yes_no' ? (q.answer ? 'Oui' : 'Non') : q.answer ? 'Vrai' : 'Faux';
    const ids = Array.isArray(q.answer) ? q.answer : [q.answer];
    if (q.type === 'single_choice' || q.type === 'multiple_choice') {
        return ids.map((id) => q.choices?.find((c) => c.id === id)?.label ?? id).join(' ; ');
    }
    return q.tolerance ? `${ids.join(' ; ')} (à ${q.tolerance} près)` : ids.join(' ; ');
}

/** An older version of an online test, read only, with its right answers. */
export default function OnlineTestVersion({ test, version }: VersionProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Tests en ligne', href: '/admissions/online-tests' },
        { title: test.title, href: `/admissions/online-tests/${test.id}/edit` },
        { title: `Version ${version.number}`, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${test.title} · version ${version.number}`} />
            <div className="flex max-w-5xl flex-col gap-6 p-4">
                <Heading
                    title={`${test.title} · version ${version.number}`}
                    description={`Publiée le ${formatDateTime(version.published_at)} · ${version.total_points} points · ${
                        version.time_limit_minutes === null ? 'durée libre' : `${version.time_limit_minutes} minutes`
                    }${version.current ? ' · version proposée aux candidats' : ''}. Lecture seule : une version publiée ne change jamais.`}
                />
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <Link href={`/admissions/online-tests/${test.id}/edit`}>Retour au test</Link>
                    </Button>
                    {!version.current && (
                        <Button type="button" onClick={() => restoreVersion(test.id, version.id, version.number)}>
                            Rétablir cette version
                        </Button>
                    )}
                </div>

                {version.content.sections.map((section, si) => (
                    <section key={si} aria-label={`Section ${si + 1}`} className="grid gap-3 rounded-xl border p-4">
                        <h2 className="text-base font-semibold">
                            Section {si + 1} · {section.title}
                        </h2>
                        {section.intro && <p className="text-muted-foreground text-sm whitespace-pre-line">{section.intro}</p>}
                        <ol className="grid gap-3">
                            {section.questions.map((q, qi) => {
                                const answer = answerText(q);
                                return (
                                    <li key={q.id} className="grid gap-1 rounded-lg border p-3 text-sm">
                                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                                            <span className="font-medium">
                                                {qi + 1}. {q.label}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {QUESTION_TYPES.find((t) => t.value === q.type)?.label} · {q.points} pt{q.points > 1 ? 's' : ''}
                                                {q.required ? ' · obligatoire' : ''}
                                            </span>
                                        </div>
                                        {q.support_text && <p className="bg-muted rounded p-2 whitespace-pre-line">{q.support_text}</p>}
                                        {(q.choices ?? []).length > 0 && (
                                            <ul className="list-disc pl-5">
                                                {(q.choices ?? []).map((c) => (
                                                    <li key={c.id}>{c.label}</li>
                                                ))}
                                            </ul>
                                        )}
                                        {answer && <p className="text-muted-foreground">Bonne réponse : {answer}</p>}
                                    </li>
                                );
                            })}
                        </ol>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
