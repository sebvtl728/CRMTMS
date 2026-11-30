import { textareaClass, WEEKS, type Grid, type Weeks } from '@/components/admissions/booklet-types';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Tab = 'centre' | 'grille';

interface CentreMonth {
    month: string;
    label: string;
    minutes: number;
    page: { observations: Weeks; visa: { by: string | null; at: string } | null };
    learner: { entries: Weeks; signed: 'on_site' | 'online' | 'paper' | null; at: string | null };
}

interface Props {
    dossier_id: string;
    person_id: string;
    trainee: string;
    training: string | null;
    parts: { centre: boolean; company: boolean; placement: boolean };
    centre: { shown: boolean; editable: boolean };
    tabs: Tab[];
    tab: Tab;
    months: CentreMonth[];
    grid: Grid | null;
    apprenticeship_url: string | null;
}

const TAB_LABEL: Record<Tab, string> = { centre: 'Centre', grille: 'Grille de compétences' };
const LEVELS = ['A', 'ECA', 'NA'] as const;

function hours(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return m === 0 ? `${h} h` : `${h} h ${String(m).padStart(2, '0')}`;
}

function signedLabel(l: CentreMonth['learner']): string {
    switch (l.signed) {
        case 'on_site':
            return `Signé sur place le ${l.at}`;
        case 'online':
            return `Signé en ligne le ${l.at}`;
        case 'paper':
            return 'Signé sur papier';
        default:
            return 'Non signé';
    }
}

/** What the learner did during the month: typed with him on this screen and signed by hand, or read only. */
function LearnerPart({ ids, m, trainee, editable }: { ids: [string, string]; m: CentreMonth; trainee: string; editable: boolean }) {
    const l = m.learner;
    // Errors of this month's panel only (one error bag per month).
    const bag = `onsite-${m.month}`;
    const errors = ((usePage().props.errors as Record<string, unknown>)[bag] ?? {}) as Record<string, string | undefined>;
    const [open, setOpen] = useState(false);
    const [values, setValues] = useState<Weeks>(l.entries);
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const writable = editable && m.page.visa === null && l.signed === null;
    const typed = WEEKS.some((w) => l.entries[w.key]);
    const options = { preserveScroll: true, errorBag: bag, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    return (
        <div className="flex flex-col gap-2 border-t pt-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-sm font-semibold">
                    Travail de l'apprenant <span className="text-muted-foreground font-normal">- {signedLabel(l)}</span>
                </h4>
                {writable && !open && (
                    <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                        Saisir avec l'apprenant
                    </Button>
                )}
            </div>
            {!open &&
                typed &&
                WEEKS.map((w) => (
                    <p key={w.key} className="text-sm whitespace-pre-line">
                        <span className="text-muted-foreground text-xs">{w.label} : </span>
                        {l.entries[w.key] ?? '-'}
                    </p>
                ))}
            {open && writable && (
                <div className="flex flex-col gap-3">
                    {WEEKS.map((w) => (
                        <div key={w.key} className="grid gap-1">
                            <label htmlFor={`learner-${m.month}-${w.key}`} className="text-muted-foreground text-xs">
                                Travail de l'apprenant - {w.label}
                            </label>
                            <textarea
                                id={`learner-${m.month}-${w.key}`}
                                rows={2}
                                maxLength={2000}
                                className={textareaClass}
                                value={values[w.key] ?? ''}
                                onChange={(e) => setValues({ ...values, [w.key]: e.target.value })}
                            />
                            <InputError message={errors[`entries.${w.key}`]} />
                        </div>
                    ))}
                    <div className="grid gap-1">
                        <label htmlFor={`learner-drawing-${m.month}`} className="text-sm font-medium">
                            Signature de {trainee}
                        </label>
                        <SignaturePad id={`learner-drawing-${m.month}`} onChange={setDrawing} invalid={!!errors.drawing} />
                        <InputError message={errors.drawing} />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() => router.put(route('sessions.booklets.learner', [...ids, m.month]), { entries: values }, options)}
                        >
                            Enregistrer
                        </Button>
                        <Button
                            size="sm"
                            disabled={busy || drawing === ''}
                            onClick={() =>
                                router.post(route('sessions.booklets.learner.sign', [...ids, m.month]), { entries: values, drawing }, options)
                            }
                        >
                            Signer
                        </Button>
                        <Button size="sm" variant="ghost" disabled={busy} onClick={() => setOpen(false)}>
                            Fermer
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

function MonthCard({ ids, m, editable, trainee }: { ids: [string, string]; m: CentreMonth; editable: boolean; trainee: string }) {
    const [values, setValues] = useState<Weeks>(m.page.observations);
    const [saving, setSaving] = useState(false);
    const frozen = m.page.visa !== null || !editable;
    const visa = () =>
        m.page.visa
            ? router.delete(route('sessions.booklets.unvisa', [...ids, m.month]), { preserveScroll: true })
            : router.post(route('sessions.booklets.visa', [...ids, m.month]), {}, { preserveScroll: true });

    return (
        <section className="flex flex-col gap-3 rounded-md border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-lg font-semibold">
                    {m.label} <span className="text-muted-foreground text-sm font-normal">- {hours(m.minutes)} au centre</span>
                </h3>
                <div className="flex flex-wrap items-center gap-2">
                    {m.page.visa && (
                        <span className="text-muted-foreground text-xs">
                            Visé par {m.page.visa.by ?? 'un utilisateur'} le {m.page.visa.at}
                        </span>
                    )}
                    {editable && (
                        <Button size="sm" variant={m.page.visa ? 'outline' : 'default'} onClick={visa}>
                            {m.page.visa ? 'Retirer le visa' : 'Viser'}
                        </Button>
                    )}
                </div>
            </div>
            {WEEKS.map((w) => (
                <div key={w.key} className="grid gap-1">
                    <label htmlFor={`obs-${m.month}-${w.key}`} className="text-muted-foreground text-xs">
                        Observations du formateur - {w.label}
                    </label>
                    <textarea
                        id={`obs-${m.month}-${w.key}`}
                        rows={2}
                        disabled={frozen}
                        className={textareaClass}
                        value={values[w.key] ?? ''}
                        onChange={(e) => setValues({ ...values, [w.key]: e.target.value })}
                    />
                </div>
            ))}
            {!frozen && (
                <div>
                    <Button
                        size="sm"
                        disabled={saving}
                        onClick={() =>
                            router.put(
                                route('sessions.booklets.observations', [...ids, m.month]),
                                { observations: values },
                                { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) },
                            )
                        }
                    >
                        Enregistrer les observations
                    </Button>
                </div>
            )}
            <LearnerPart key={`${m.learner.signed ?? ''}-${m.page.visa?.at ?? ''}`} ids={ids} m={m} trainee={trainee} editable={editable} />
        </section>
    );
}

function GridTable({ ids, grid, parts, centre }: { ids: [string, string]; grid: Grid; parts: Props['parts']; centre: Props['centre'] }) {
    const set = (key: string, level: string | null) =>
        router.put(route('sessions.booklets.grid', ids), { key, level: level ?? '' }, { preserveScroll: true, only: ['grid'] });

    if (grid.types.length === 0) {
        return (
            <p className="text-muted-foreground text-sm">
                La formation n'a pas de grille de compétences (Catalogue › la formation › Modifier, section « Compétences »).
            </p>
        );
    }
    const cols = 1 + (centre.shown ? 1 : 0) + (parts.company ? 1 : 0);

    return (
        <div className="flex flex-col gap-4">
            <p className="text-muted-foreground text-sm">
                A : acquis - ECA : en cours d'acquisition - NA : non acquis.{parts.company && ' La colonne entreprise est remplie par le tuteur.'}
            </p>
            {grid.orphans > 0 && (
                <p className="text-muted-foreground text-sm">{grid.orphans} évaluation(s) portent sur des savoir-faire retirés de la formation.</p>
            )}
            <div className="overflow-x-auto rounded-md border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left">
                        <tr>
                            <th className="px-3 py-2 font-medium">Savoir-faire</th>
                            {centre.shown && <th className="px-3 py-2 font-medium">Centre</th>}
                            {parts.company && <th className="px-3 py-2 font-medium">Entreprise</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {grid.types.map((at, i) => [
                            <tr key={`at-${i}`} className="bg-muted/30 border-t">
                                <td colSpan={cols} className="px-3 py-2 font-semibold">
                                    Activité type {i + 1} - {at.title}
                                </td>
                            </tr>,
                            ...at.competences.flatMap((cp, j) => [
                                <tr key={`cp-${i}-${j}`} className="border-t">
                                    <td colSpan={cols} className="px-3 py-2 font-medium italic">
                                        {cp.title}
                                    </td>
                                </tr>,
                                ...cp.skills.map((skill) => (
                                    <tr key={skill.key} className="border-t">
                                        <td className="px-3 py-2 pl-6">{skill.title}</td>
                                        {centre.shown && !centre.editable && (
                                            <td className="px-3 py-2">{skill.centre ?? <span className="text-muted-foreground">-</span>}</td>
                                        )}
                                        {centre.editable && (
                                            <td className="px-3 py-2">
                                                <div className="flex gap-1" role="group" aria-label={`Centre : ${skill.title}`}>
                                                    {LEVELS.map((level) => (
                                                        <Button
                                                            key={level}
                                                            type="button"
                                                            size="sm"
                                                            variant={skill.centre === level ? 'default' : 'outline'}
                                                            aria-pressed={skill.centre === level}
                                                            onClick={() => set(skill.key, skill.centre === level ? null : level)}
                                                        >
                                                            {level}
                                                        </Button>
                                                    ))}
                                                </div>
                                            </td>
                                        )}
                                        {parts.company && (
                                            <td className="px-3 py-2">{skill.company ?? <span className="text-muted-foreground">-</span>}</td>
                                        )}
                                    </tr>
                                )),
                            ]),
                        ])}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default function BookletShow({ dossier_id, person_id, trainee, training, parts, centre, tabs, tab, months, grid, apprenticeship_url }: Props) {
    const ids: [string, string] = [dossier_id, person_id];
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Livrets', href: '/livrets' },
        { title: trainee, href: `/livrets/${dossier_id}/${person_id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Livret de ${trainee}`} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading title={`Livret de ${trainee}`} description={training ?? undefined} />
                    <div className="flex flex-wrap gap-2">
                        {centre.shown && (
                            <Button variant="outline" asChild>
                                <a href={route('sessions.booklets.pdf', ids)} target="_blank" rel="noreferrer">
                                    PDF
                                </a>
                            </Button>
                        )}
                        {apprenticeship_url && (
                            <Button variant="outline" asChild>
                                <Link href={apprenticeship_url}>Livret d'apprentissage</Link>
                            </Button>
                        )}
                    </div>
                </div>

                <nav className="flex flex-wrap gap-1 border-b" aria-label="Onglets du livret">
                    {tabs.map((t) => (
                        <Link
                            key={t}
                            href={route('sessions.booklets.show', ids) + `?onglet=${t}`}
                            preserveScroll
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm',
                                tab === t ? 'border-primary font-medium' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                            aria-current={tab === t ? 'page' : undefined}
                        >
                            {TAB_LABEL[t]}
                        </Link>
                    ))}
                </nav>

                {tab === 'centre' && !centre.editable && (
                    <p className="text-muted-foreground text-sm">
                        Ce livret n'a plus de partie centre : les pages déjà saisies restent consultables, en lecture seule.
                    </p>
                )}
                {tab === 'centre' &&
                    (months.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Aucune séance au centre pour le moment.</p>
                    ) : (
                        <div className="flex flex-col gap-4">
                            {months.map((m) => (
                                <MonthCard key={`${m.month}-${m.page.visa?.at ?? ''}`} ids={ids} m={m} editable={centre.editable} trainee={trainee} />
                            ))}
                        </div>
                    ))}
                {tab === 'grille' && grid && <GridTable ids={ids} grid={grid} parts={parts} centre={centre} />}
            </div>
        </AppLayout>
    );
}
