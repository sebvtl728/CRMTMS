import InputError from '@/components/input-error';
import { CodeSignature } from '@/components/public/code-signature';
import { PLACE_LABEL, WEEKS, textareaClass, type Place, type Weeks } from '@/components/sessions/booklet-types';
import { JournalRows, PendingNotice, type MonthJournal } from '@/components/sessions/journal-rows';
import { PublicBookletShell as Shell } from '@/components/sessions/public-booklet-shell';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { sendJson } from '@/lib/sessions';
import { router } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface PublicPage {
    place: Place;
    entries: Weeks;
    observations: Weeks | null;
    /** « Signé sur place le … » when the page was signed already: read only. */
    signed?: string | null;
    /** The séances of the centre page, and what the trainer wrote by week. */
    journal?: MonthJournal;
    trainer?: Weeks;
}

interface GridType {
    title: string;
    competences: { title: string; skills: { key: string; title: string; level: string | null }[] }[];
}

export interface CompanyBookletProps {
    state: 'open' | 'invalid';
    signer?: 'trainee' | 'tutor' | 'legal';
    month_label?: string;
    organisme?: string;
    apprentice?: string;
    employer?: string | null;
    training?: string | null;
    expires_on?: string;
    pages?: PublicPage[];
    grid?: GridType[] | null;
    save_url?: string;
    code_url?: string;
    sign_url?: string;
}

const LEVELS = ['A', 'ECA', 'NA'] as const;

/**
 * The monthly page of the apprenticeship booklet opened by a link (company
 * part of the follow-up booklet): the apprentice types his weeks (company
 * page, and centre page of the month when the centre lists it) and signs;
 * the tutor reads them, writes his observations, marks the company column of
 * the grid and signs. The legal representative of a minor apprentice reads
 * the company page (and what the tutor wrote, if anything) and signs.
 */
export function PublicCompanyBooklet(props: CompanyBookletProps) {
    if (props.state !== 'open') {
        return (
            <Shell title="Livret d'apprentissage">
                <p className="rounded-md border p-4 text-sm">
                    Ce lien n'est pas valable : il a expiré, la page a déjà été signée ou le lien a été renouvelé.
                </p>
            </Shell>
        );
    }
    return <OpenBooklet {...props} />;
}

function OpenBooklet({
    signer,
    month_label,
    organisme,
    apprentice,
    employer,
    training,
    expires_on,
    pages = [],
    grid,
    save_url,
    code_url,
    sign_url,
}: CompanyBookletProps) {
    const isTutor = signer === 'tutor';
    const isLegal = signer === 'legal';
    const writes = signer === 'trainee';
    const [entries, setEntries] = useState<Record<string, Weeks>>(Object.fromEntries(pages.map((p) => [p.place, p.entries])));
    const [observations, setObservations] = useState<Weeks | null>(pages[0]?.observations ?? null);
    const [marks, setMarks] = useState<Record<string, string | null>>(
        Object.fromEntries((grid ?? []).flatMap((t) => t.competences.flatMap((c) => c.skills.map((s) => [s.key, s.level])))),
    );
    const [dirty, setDirty] = useState<Record<string, unknown> | null>(null);
    const [saved, setSaved] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [codeSent, setCodeSent] = useState(false);
    const [code, setCode] = useState('');
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});
    const [done, setDone] = useState(false);
    const pending = useRef<Record<string, unknown> | null>(null);
    pending.current = dirty;

    // Puts back what could not be saved under what was typed since (the newest wins), so nothing typed is lost.
    const restore = (body: Record<string, unknown>) => {
        const since = pending.current ?? {};
        const back: Record<string, unknown> = { ...body };
        for (const [key, value] of Object.entries(since)) {
            if (key === 'marks') back.marks = [...((back.marks as unknown[]) ?? []), ...(value as unknown[])];
            else if (key === 'entries') {
                const merged: Record<string, Weeks> = { ...((back.entries as Record<string, Weeks>) ?? {}) };
                for (const [place, weeks] of Object.entries(value as Record<string, Weeks>)) merged[place] = { ...(merged[place] ?? {}), ...weeks };
                back.entries = merged;
            } else back[key] = { ...((back[key] as object) ?? {}), ...(value as object) };
        }
        pending.current = back;
        setDirty(back);
    };

    // Sends what was typed; false (and kept to send again) when it could not be saved.
    const save = async (): Promise<boolean> => {
        const body = pending.current;
        if (!body || !save_url) return true;
        pending.current = null;
        setDirty(null);
        setSaved('saving');
        let answer;
        try {
            answer = await sendJson('POST', save_url, body);
        } catch {
            restore(body);
            setSaved('error');
            return false;
        }
        if (answer.status === 404) {
            router.reload();
            return false;
        }
        if (answer.ok) {
            setSaved('saved');
            return true;
        }
        // An unknown skill (the grid changed meanwhile) would fail every time: those marks are dropped, the texts kept.
        const marksRefused = answer.status === 422 && Object.keys(answer.errors).some((k) => k === 'key' || k === 'level' || k.startsWith('marks'));
        restore(marksRefused ? Object.fromEntries(Object.entries(body).filter(([k]) => k !== 'marks')) : body);
        setSaved('error');
        setErrors({
            ...answer.errors,
            general: marksRefused ? "Une évaluation n'a pas pu être enregistrée : vérifiez la grille." : (answer.message ?? undefined),
        });

        return false;
    };

    // Saved as typed: every 10 seconds when something changed, and on leaving a field.
    useEffect(() => {
        const timer = window.setInterval(() => void save(), 10000);
        return () => window.clearInterval(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const merge = (patch: Record<string, unknown>) => {
        const next: Record<string, unknown> = { ...(pending.current ?? {}) };
        for (const [key, value] of Object.entries(patch)) {
            const current = next[key];
            next[key] =
                key === 'marks'
                    ? [...((current as unknown[]) ?? []), ...(value as unknown[])]
                    : key === 'entries'
                      ? Object.fromEntries(
                            Object.entries({ ...((current as Record<string, Weeks>) ?? {}) }).concat(
                                Object.entries(value as Record<string, Weeks>).map(([place, weeks]) => [
                                    place,
                                    { ...(((current as Record<string, Weeks>) ?? {})[place] ?? {}), ...weeks },
                                ]),
                            ),
                        )
                      : { ...((current as object) ?? {}), ...(value as object) };
        }
        setDirty(next);
        pending.current = next;
        setSaved('idle');
    };

    const askCode = async () => {
        if (!code_url) return;
        setBusy(true);
        try {
            if (!(await save())) return;
            const answer = await sendJson('POST', code_url);
            if (answer.ok) {
                setCodeSent(true);
                setErrors({});
            } else if (answer.status === 404) router.reload();
            else setErrors({ general: answer.message ?? undefined });
        } catch {
            setErrors({ general: 'Connexion impossible : réessayez dans un instant.' });
        } finally {
            setBusy(false);
        }
    };

    // Never signs a page whose last typing is not saved.
    const sign = async () => {
        if (!sign_url) return;
        setBusy(true);
        try {
            if (!(await save())) return;
            const answer = await sendJson('POST', sign_url, {
                code,
                drawing,
                fingerprint: pages.find((p) => p.journal)?.journal?.fingerprint,
            });
            if (answer.ok) setDone(true);
            else if (answer.status === 404) router.reload();
            else if (answer.status === 409) {
                // The trainer changed the month meanwhile: the page shows it again, what was typed stays.
                setErrors({ general: answer.message ?? undefined });
                router.reload();
            } else
                setErrors({
                    code: answer.errors.code,
                    drawing: answer.errors.drawing,
                    general: answer.errors.code || answer.errors.drawing ? undefined : (answer.message ?? undefined),
                });
        } catch {
            setErrors({ general: 'Connexion impossible : réessayez dans un instant.' });
        } finally {
            setBusy(false);
        }
    };

    const title = `Livret d'apprentissage - ${month_label}`;
    const subtitle = [organisme, isTutor ? `apprenti : ${apprentice}` : apprentice, employer, training].filter(Boolean).join(' · ');

    if (done) {
        return (
            <Shell title={title} subtitle={subtitle}>
                <p className="flex items-center gap-2 rounded-md border p-4 text-sm" role="status">
                    <CheckCircle2 className="h-5 w-5 text-green-600" />
                    Merci, votre page de {month_label?.toLowerCase()} est signée.
                </p>
            </Shell>
        );
    }

    return (
        <Shell title={title} subtitle={subtitle}>
            <p className="text-sm">
                {isTutor
                    ? "Lisez les travaux de l'apprenti, écrivez vos observations semaine par semaine, évaluez ses compétences en entreprise, puis signez."
                    : isLegal
                      ? `En tant que représentant légal de ${apprentice}, lisez sa page de suivi du mois, puis signez-la.`
                      : 'Décrivez les travaux effectués chaque semaine : activités, travaux réalisés, responsabilités confiées, initiatives prises. Puis signez.'}{' '}
                Ce lien est valable jusqu'au {expires_on}.{isLegal ? '' : ' Ce que vous écrivez est enregistré au fur et à mesure.'}
            </p>

            {pages.map((page) => (
                <section key={page.place} className="flex flex-col gap-3 rounded-md border p-4">
                    <h2 className="font-semibold">
                        Travaux effectués {PLACE_LABEL[page.place].toLowerCase()}
                        {page.signed && <span className="text-muted-foreground text-sm font-normal"> - {page.signed}</span>}
                    </h2>
                    {page.journal && (
                        <>
                            <JournalRows rows={page.journal.rows} label="Séances du mois" />
                            {page.journal.added.length > 0 && (
                                <>
                                    <h3 className="text-sm font-semibold">Ajouté après la signature</h3>
                                    <JournalRows rows={page.journal.added} label="Séances ajoutées après la signature" />
                                </>
                            )}
                            {WEEKS.filter((w) => page.trainer?.[w.key]).map((w) => (
                                <p key={w.key} className="text-sm whitespace-pre-line">
                                    <span className="text-muted-foreground">Formateur, {w.label.toLowerCase()} : </span>
                                    {page.trainer?.[w.key]}
                                </p>
                            ))}
                            <PendingNotice journal={page.journal} month={month_label ?? 'ce mois'} />
                            {!page.signed && <p className="text-sm">Ce que je veux ajouter (facultatif) :</p>}
                        </>
                    )}
                    {WEEKS.map((w) => (
                        <div key={w.key} className="grid gap-2">
                            {!isTutor && (page.signed || !writes) ? (
                                <p className="text-sm">
                                    <span className="font-medium">{w.label} : </span>
                                    <span className="whitespace-pre-line">
                                        {page.entries[w.key] ?? <span className="text-muted-foreground">rien de saisi</span>}
                                    </span>
                                    {isLegal && page.observations?.[w.key] && (
                                        <span className="text-muted-foreground block whitespace-pre-line">Tuteur : {page.observations[w.key]}</span>
                                    )}
                                </p>
                            ) : isTutor ? (
                                <>
                                    <p className="text-sm">
                                        <span className="font-medium">{w.label} - apprenti : </span>
                                        <span className="whitespace-pre-line">
                                            {page.entries[w.key] ?? <span className="text-muted-foreground">rien de saisi</span>}
                                        </span>
                                    </p>
                                    <Label htmlFor={`obs-${w.key}`}>Vos observations - {w.label}</Label>
                                    <textarea
                                        id={`obs-${w.key}`}
                                        rows={3}
                                        maxLength={2000}
                                        className={textareaClass}
                                        value={observations?.[w.key] ?? ''}
                                        onChange={(e) => {
                                            setObservations({ ...(observations as Weeks), [w.key]: e.target.value });
                                            merge({ observations: { [w.key]: e.target.value } });
                                        }}
                                        onBlur={() => void save()}
                                    />
                                    <InputError message={errors[`observations.${w.key}`]} />
                                </>
                            ) : (
                                <>
                                    <Label htmlFor={`${page.place}-${w.key}`}>{w.label}</Label>
                                    <textarea
                                        id={`${page.place}-${w.key}`}
                                        rows={3}
                                        maxLength={2000}
                                        className={textareaClass}
                                        value={entries[page.place]?.[w.key] ?? ''}
                                        onChange={(e) => {
                                            setEntries({ ...entries, [page.place]: { ...entries[page.place], [w.key]: e.target.value } });
                                            merge({ entries: { [page.place]: { [w.key]: e.target.value } } });
                                        }}
                                        onBlur={() => void save()}
                                    />
                                    <InputError message={errors[`entries.${page.place}.${w.key}`]} />
                                </>
                            )}
                        </div>
                    ))}
                </section>
            ))}

            {isTutor && grid && grid.length > 0 && (
                <section className="flex flex-col gap-3 rounded-md border p-4">
                    <h2 className="font-semibold">Compétences en entreprise</h2>
                    <p className="text-muted-foreground text-sm">A : acquis - ECA : en cours d'acquisition - NA : non acquis.</p>
                    {grid.map((t, i) => (
                        <div key={i} className="flex flex-col gap-2">
                            <h3 className="text-sm font-semibold">
                                Activité type {i + 1} - {t.title}
                            </h3>
                            {t.competences.map((c, j) => (
                                <div key={j} className="flex flex-col gap-2 pl-2">
                                    <p className="text-sm italic">{c.title}</p>
                                    {c.skills.map((s) => (
                                        <div key={s.key} className="flex flex-wrap items-center justify-between gap-2 pl-2 text-sm">
                                            <span>{s.title}</span>
                                            <span className="flex gap-1" role="group" aria-label={s.title}>
                                                {LEVELS.map((level) => (
                                                    <Button
                                                        key={level}
                                                        type="button"
                                                        size="sm"
                                                        variant={marks[s.key] === level ? 'default' : 'outline'}
                                                        aria-pressed={marks[s.key] === level}
                                                        onClick={() => {
                                                            const value = marks[s.key] === level ? null : level;
                                                            setMarks({ ...marks, [s.key]: value });
                                                            merge({ marks: [{ key: s.key, level: value ?? '' }] });
                                                        }}
                                                    >
                                                        {level}
                                                    </Button>
                                                ))}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ))}
                        </div>
                    ))}
                </section>
            )}

            <p className="text-muted-foreground text-xs" aria-live="polite">
                {saved === 'saving'
                    ? 'Enregistrement…'
                    : saved === 'saved'
                      ? 'Enregistré.'
                      : saved === 'error'
                        ? "L'enregistrement a échoué : votre texte est gardé et sera renvoyé."
                        : ''}
            </p>

            <CodeSignature
                codeSent={codeSent}
                code={code}
                drawing={drawing}
                busy={busy}
                errors={errors}
                signLabel={`Signer la page de ${month_label?.toLowerCase()}`}
                onCode={setCode}
                onDrawing={setDrawing}
                onAskCode={askCode}
                onSign={sign}
            />
        </Shell>
    );
}
