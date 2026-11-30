import { BookletMonths } from '@/components/admissions/booklet-months';
import { SendButtons } from '@/components/admissions/booklet-send-buttons';
import { textareaClass, WEEKS, type BookletMonthRow, type Grid, type Weeks } from '@/components/admissions/booklet-types';
import InputError from '@/components/input-error';
import SignaturePad from '@/components/signature-pad';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import { useState } from 'react';

export type BookletTab = 'centre' | 'entreprise' | 'grille';

interface CentreMonth {
    month: string;
    label: string;
    minutes: number;
    /** A finished month whose page is not visaed yet. */
    to_visa: boolean;
    page: { observations: Weeks; visa: { by: string | null; at: string } | null };
    learner: { entries: Weeks; signed: 'on_site' | 'online' | 'paper' | null; at: string | null };
}

/** The company months of the apprenticeship booklet (module Admissions), for an apprentice the viewer follows. */
interface CompanyPart {
    candidature: {
        id: string;
        apprentice: string;
        apprentice_email: string | null;
        tutor: string | null;
        tutor_email: string | null;
        employer: string | null;
    };
    months: BookletMonthRow[];
    pdf_url: string;
}

/** BookletView (server): the same data on the « Suivi » page (prop `booklet`) and on the Livrets page. */
export interface FollowUpBookletData {
    dossier_id: string;
    person_id: string;
    parts: { centre: boolean; company: boolean; placement: boolean };
    centre: { shown: boolean; editable: boolean };
    tabs: BookletTab[];
    tab: BookletTab;
    months: CentreMonth[];
    /** The next month with séances, not open yet. */
    upcoming?: { month: string; label: string; opens_on: string; first_seance: string } | null;
    grid: Grid | null;
    company: CompanyPart | null;
}

const TAB_LABEL: Record<BookletTab, string> = { centre: 'Centre', entreprise: 'Entreprise', grille: 'Grille de compétences' };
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
                    {m.to_visa && <Badge variant="outline">À viser</Badge>}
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

function GridTable({
    ids,
    grid,
    parts,
    centre,
    only,
}: {
    ids: [string, string];
    grid: Grid;
    parts: FollowUpBookletData['parts'];
    centre: FollowUpBookletData['centre'];
    only: string[];
}) {
    const set = (key: string, level: string | null) =>
        router.put(route('sessions.booklets.grid', ids), { key, level: level ?? '' }, { preserveScroll: true, only });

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

/**
 * The follow-up booklet of a trainee: sub-tabs by profile (Centre, Entreprise
 * for an apprentice, Grille de compétences), each write redirecting back to
 * the page and sub-tab it came from. `hrefFor` builds a sub-tab's URL,
 * `only` names the props a sub-tab change or a grid mark reloads.
 */
export function FollowUpBooklet({
    booklet,
    trainee,
    hrefFor,
    only,
}: {
    booklet: FollowUpBookletData;
    trainee: string;
    hrefFor: (tab: BookletTab) => string;
    only: string[];
}) {
    const ids: [string, string] = [booklet.dossier_id, booklet.person_id];
    const { tab, centre, company } = booklet;

    return (
        <div className="flex flex-col gap-4">
            <nav className="flex flex-wrap gap-1 border-b" aria-label="Parties du livret">
                {booklet.tabs.map((t) => (
                    <Link
                        key={t}
                        href={hrefFor(t)}
                        only={only}
                        preserveState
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
            {tab === 'centre' && booklet.upcoming && (
                <div className="bg-muted text-muted-foreground flex flex-wrap items-center justify-between gap-2 rounded-xl border p-4 text-sm">
                    <span className="text-foreground font-medium">{booklet.upcoming.label}</span>
                    <span>
                        S’ouvre le {booklet.upcoming.opens_on} · première séance le {booklet.upcoming.first_seance}
                    </span>
                </div>
            )}
            {tab === 'centre' &&
                (booklet.months.length === 0 ? (
                    !booklet.upcoming && <p className="text-muted-foreground text-sm">Aucune séance au centre pour le moment.</p>
                ) : (
                    <div className="flex flex-col gap-4">
                        {booklet.months.map((m) => (
                            <MonthCard key={`${m.month}-${m.page.visa?.at ?? ''}`} ids={ids} m={m} editable={centre.editable} trainee={trainee} />
                        ))}
                    </div>
                ))}
            {tab === 'entreprise' && company && (
                <div className="flex flex-col gap-3">
                    <p className="text-muted-foreground text-sm">
                        {[
                            company.candidature.employer,
                            company.candidature.tutor ? `tuteur : ${company.candidature.tutor}` : 'tuteur à indiquer dans le contrat',
                        ]
                            .filter(Boolean)
                            .join(' - ')}
                    </p>
                    <BookletMonths candidatureId={company.candidature.id} months={company.months}>
                        {(m) => <SendButtons candidature={company.candidature} month={m} />}
                    </BookletMonths>
                </div>
            )}
            {tab === 'grille' && booklet.grid && <GridTable ids={ids} grid={booklet.grid} parts={booklet.parts} centre={centre} only={only} />}

            {(centre.shown || company) && (
                <div className="flex flex-wrap justify-end gap-2">
                    {centre.shown && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('sessions.booklets.pdf', ids)} target="_blank" rel="noreferrer">
                                <FileDown className="h-4 w-4" />
                                Télécharger le PDF
                            </a>
                        </Button>
                    )}
                    {company && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={company.pdf_url} target="_blank" rel="noreferrer">
                                <FileDown className="h-4 w-4" />
                                PDF du livret d'apprentissage
                            </a>
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
