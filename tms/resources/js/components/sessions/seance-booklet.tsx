import InputError from '@/components/input-error';
import { textareaClass } from '@/components/sessions/booklet-types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { sendJson } from '@/lib/sessions';
import { router } from '@inertiajs/react';
import { ChevronDown, History, ListChecks, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Trainee {
    enrolment_id: string;
    dossier_id: string;
    person_id: string;
    name: string;
    /** « absent » whatever its kind; null: not entered yet. */
    status: 'present' | 'partial' | 'absent' | null;
    /** The user may write on him. */
    can: boolean;
    /** A catch-up of another session. */
    guest: boolean;
    observation: string | null;
    marks: Record<string, string>;
    /** Competences of this grid his own training does not have. */
    missing: string[];
    locked: 'visa' | 'signed' | null;
}

interface Competence {
    key: string;
    title: string;
    skills: { key: string; title: string }[];
}

/** The booklet of a séance (SeanceBookletController::payload). */
export interface SeanceBookletData {
    revision: number;
    work: string | null;
    competences: string[];
    saved_at: string | null;
    previous: { work: string | null; competences: string[] } | null;
    types: { title: string; competences: Competence[] }[];
    closed: 'cancelled' | 'future' | 'scope' | null;
    trainees: Trainee[];
    kept?: string[];
}

/** A text of the page: not saved yet (or refused), being saved, and how to save it. */
interface Draft {
    dirty: () => boolean;
    running: () => boolean;
    save: () => Promise<void>;
}

const drafts = new Set<Draft>();

/** Every text saved; false when one is still refused. */
async function settle(): Promise<boolean> {
    for (const draft of drafts) {
        for (let i = 0; i < 100 && draft.running(); i++) await new Promise((resolve) => window.setTimeout(resolve, 100));
        if (draft.dirty()) await draft.save();
    }

    return [...drafts].every((draft) => !draft.dirty() && !draft.running());
}

/** Leaving for another page waits for the saves: a refused text is never lost without a word. */
function useDraft(draft: Draft) {
    const current = useRef(draft);
    current.current = draft;
    useEffect(() => {
        const registered: Draft = {
            dirty: () => current.current.dirty(),
            running: () => current.current.running(),
            save: () => current.current.save(),
        };
        drafts.add(registered);

        return () => {
            drafts.delete(registered);
        };
    }, []);
}

const LEVELS = ['A', 'ECA', 'NA'] as const;
const CLOSED = {
    cancelled: 'Cette séance est annulée : son livret ne se remplit plus.',
    future: "Cette séance n'a pas encore eu lieu : son livret se remplit le jour même ou après.",
    scope: 'Les livrets de ces stagiaires ne sont pas dans votre périmètre.',
};
const OFFLINE = "Connexion impossible : votre texte reste à l'écran, réessayez dans un instant.";

const attended = (t: Trainee) => t.status === 'present' || t.status === 'partial';

/**
 * The booklet of the group, filled once: the work and the competences seen
 * (saved as typed), then a mark and an observation per trainee. A save never
 * overwrites what someone else wrote since (revision, 409).
 */
export function SeanceBooklet({ seanceId, booklet, onAttendance }: { seanceId: string; booklet: SeanceBookletData; onAttendance: () => void }) {
    const [trainees, setTrainees] = useState(booklet.trainees);
    const [work, setWork] = useState(booklet.work ?? '');
    const [seen, setSeen] = useState(booklet.competences);
    const [choosing, setChoosing] = useState(false);
    const [saved, setSaved] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [savedAt, setSavedAt] = useState(booklet.saved_at);
    const [error, setError] = useState<string | null>(null);
    const [conflict, setConflict] = useState(false);
    const draft = useRef({ work: booklet.work ?? '', competences: booklet.competences });
    const revision = useRef(booklet.revision);
    const dirty = useRef(false);
    const running = useRef(false);
    const stopped = useRef(false);
    const timer = useRef<number | undefined>(undefined);
    const editable = booklet.closed === null;

    // The attendance changed: only the trainees are taken back, never the text being typed nor its revision.
    useEffect(() => setTrainees(booklet.trainees), [booklet.trainees]);

    // One save at a time; what was typed meanwhile goes in the next one.
    const save = async () => {
        window.clearTimeout(timer.current);
        if (running.current || !dirty.current || stopped.current) return;
        running.current = true;
        dirty.current = false;
        setSaved('saving');
        let again = false;
        try {
            const answer = await sendJson<SeanceBookletData>('PUT', route('seances.booklet.work', seanceId), {
                ...draft.current,
                revision: revision.current,
            });
            if (answer.ok && answer.data) {
                revision.current = answer.data.revision;
                setSavedAt(answer.data.saved_at);
                setSaved('saved');
                setError(null);
                again = dirty.current;
            } else {
                dirty.current = true;
                stopped.current = answer.status === 409;
                setConflict(stopped.current);
                setSaved('error');
                setError(answer.errors.work ?? answer.message);
            }
        } catch {
            dirty.current = true;
            setSaved('error');
            setError(OFFLINE);
        } finally {
            running.current = false;
        }
        if (again) void save();
    };
    const saveRef = useRef(save);
    saveRef.current = save;

    useEffect(() => {
        const leaving = (e: BeforeUnloadEvent) => {
            if (dirty.current || running.current) e.preventDefault();
        };
        window.addEventListener('beforeunload', leaving);

        return () => {
            window.removeEventListener('beforeunload', leaving);
            void saveRef.current();
        };
    }, []);

    useDraft({ dirty: () => dirty.current, running: () => running.current, save });
    useEffect(() => {
        let leaving = false;

        return router.on('before', (event) => {
            const visit = event.detail.visit;
            if (leaving || visit.prefetch || visit.method !== 'get' || visit.url.pathname === window.location.pathname) return;
            if (![...drafts].some((draft) => draft.dirty() || draft.running())) return;
            event.preventDefault();
            void settle().then((clean) => {
                if (!clean && !window.confirm("Un texte n'est pas enregistré. Quitter la page et le perdre ?")) return;
                leaving = true;
                router.visit(visit.url);
            });
        });
    }, []);

    const change = (patch: Partial<{ work: string; competences: string[] }>) => {
        draft.current = { ...draft.current, ...patch };
        if (patch.work !== undefined) setWork(patch.work);
        if (patch.competences !== undefined) setSeen(patch.competences);
        dirty.current = true;
        setSaved('idle');
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => void saveRef.current(), 1500);
    };

    const all = booklet.types.flatMap((t) => t.competences);
    const toggle = (key: string) => change({ competences: seen.includes(key) ? seen.filter((k) => k !== key) : [...seen, key] });
    const previous = booklet.previous;
    const takeBack = () => {
        if (!previous) return;
        change({
            work: [work.trim(), previous.work ?? ''].filter(Boolean).join('\n'),
            competences: [...new Set([...seen, ...previous.competences])],
        });
    };

    return (
        <section aria-labelledby="booklet_title" className="flex flex-col gap-6 rounded-md border p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="booklet_title" className="text-lg font-semibold">
                    Livret du groupe
                </h2>
                <p className="text-muted-foreground text-sm" aria-live="polite">
                    {saved === 'saving' ? 'Enregistrement…' : saved === 'error' ? 'Non enregistré' : savedAt ? `Enregistré le ${savedAt}` : ''}
                </p>
            </div>
            {booklet.closed && <p className="text-sm">{CLOSED[booklet.closed]}</p>}

            <div className="grid gap-2">
                <Label htmlFor="work">Travail réalisé</Label>
                <textarea
                    id="work"
                    rows={4}
                    maxLength={2000}
                    disabled={!editable}
                    className={textareaClass}
                    placeholder="Ce que le groupe a travaillé pendant la séance"
                    value={work}
                    onChange={(e) => change({ work: e.target.value })}
                    onBlur={() => void save()}
                />
                {error && (
                    <div role="alert" className="flex flex-wrap items-center gap-3">
                        <p className="text-destructive text-sm">{error}</p>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11"
                            onClick={() => {
                                if (!conflict) void save();
                                else {
                                    dirty.current = false;
                                    window.location.reload();
                                }
                            }}
                        >
                            {conflict ? 'Recharger la page' : 'Réessayer'}
                        </Button>
                    </div>
                )}
                {editable && previous && (
                    <Button type="button" variant="outline" className="h-11 justify-self-start" onClick={takeBack}>
                        <History className="h-4 w-4" />
                        Reprendre la séance précédente
                    </Button>
                )}
            </div>

            {all.length > 0 && (
                <div className="grid gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold">Compétences vues</h3>
                        {editable && (
                            <Button type="button" variant="outline" className="h-11" aria-expanded={choosing} onClick={() => setChoosing(!choosing)}>
                                <ListChecks className="h-4 w-4" />
                                {choosing ? 'Fermer la liste' : 'Choisir'}
                            </Button>
                        )}
                    </div>
                    {choosing && editable && (
                        <div className="grid gap-4 rounded-md border p-3">
                            {[
                                { title: 'Vues à la séance précédente', competences: all.filter((c) => previous?.competences.includes(c.key)) },
                                ...booklet.types.map((t) => ({
                                    ...t,
                                    competences: t.competences.filter((c) => !previous?.competences.includes(c.key)),
                                })),
                            ]
                                .filter((group) => group.competences.length > 0)
                                .map((group, i) => (
                                    <fieldset key={i} className="grid">
                                        <legend className="text-muted-foreground text-sm">{group.title}</legend>
                                        {group.competences.map((c) => (
                                            <label key={c.key} className="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                                                <Checkbox checked={seen.includes(c.key)} onCheckedChange={() => toggle(c.key)} />
                                                {c.title}
                                            </label>
                                        ))}
                                    </fieldset>
                                ))}
                        </div>
                    )}
                    {seen.length === 0 && !choosing && <p className="text-muted-foreground text-sm">Aucune compétence choisie.</p>}
                    {seen.length > 0 && editable && !trainees.some((t) => t.can && attended(t)) && (
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <p>Les cotes attendent les présences.</p>
                            <Button type="button" variant="outline" className="h-11" onClick={onAttendance}>
                                Saisir les présences
                            </Button>
                        </div>
                    )}
                    {all
                        .filter((c) => seen.includes(c.key))
                        .map((c) => (
                            <CompetenceMarks
                                key={c.key}
                                seanceId={seanceId}
                                competence={c}
                                trainees={trainees}
                                editable={editable}
                                onTrainees={setTrainees}
                            />
                        ))}
                </div>
            )}

            <div className="grid gap-2">
                <h3 className="font-semibold">
                    Observations <span className="text-muted-foreground text-sm font-normal">- facultatif, lu par le stagiaire avant de signer</span>
                </h3>
                <ul className="divide-y">
                    {trainees.map((t) => (
                        <li key={t.enrolment_id} className="grid gap-2 py-2">
                            <Observation seanceId={seanceId} trainee={t} editable={editable} onTrainees={setTrainees} />
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

/** The marks of a competence: the whole group at once, then each trainee; its skills folded under it. */
function CompetenceMarks({
    seanceId,
    competence,
    trainees,
    editable,
    onTrainees,
}: {
    seanceId: string;
    competence: Competence;
    trainees: Trainee[];
    editable: boolean;
    onTrainees: (t: Trainee[]) => void;
}) {
    const [detailed, setDetailed] = useState(false);

    return (
        <div className="grid gap-3 rounded-md border p-3">
            <KeyMarks seanceId={seanceId} item={competence} of={competence.key} {...{ trainees, editable, onTrainees }} />
            {competence.skills.length > 0 && (
                <Button
                    type="button"
                    variant="ghost"
                    className="h-11 justify-self-start"
                    aria-expanded={detailed}
                    onClick={() => setDetailed(!detailed)}
                >
                    <ChevronDown className={`h-4 w-4 transition-transform ${detailed ? 'rotate-180' : ''}`} />
                    {detailed ? 'Replier les savoir-faire' : 'Détailler les savoir-faire'}
                </Button>
            )}
            {detailed &&
                competence.skills.map((s) => (
                    <div key={s.key} className="border-t pt-3">
                        <KeyMarks seanceId={seanceId} item={s} of={competence.key} {...{ trainees, editable, onTrainees }} />
                    </div>
                ))}
        </div>
    );
}

function KeyMarks({
    seanceId,
    item,
    of,
    trainees,
    editable,
    onTrainees,
}: {
    seanceId: string;
    item: { key: string; title: string };
    /** The competence it belongs to (itself, or the one of a skill). */
    of: string;
    trainees: Trainee[];
    editable: boolean;
    onTrainees: (t: Trainee[]) => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [kept, setKept] = useState<{ names: string[]; level: string } | null>(null);
    const present = trainees.some((t) => t.can && attended(t) && !t.missing.includes(of));

    const mark = async (level: string | null, trainee?: Trainee, replace = false) => {
        setBusy(true);
        setError(null);
        setKept(null);
        try {
            const answer = await sendJson<SeanceBookletData>('PUT', route('seances.booklet.mark', seanceId), {
                key: item.key,
                level: level ?? '',
                replace,
                ...(trainee ? { dossier_id: trainee.dossier_id, person_id: trainee.person_id } : {}),
            });
            if (answer.ok && answer.data) {
                onTrainees(answer.data.trainees);
                if ((answer.data.kept ?? []).length > 0 && level) setKept({ names: answer.data.kept ?? [], level });
            } else setError(Object.values(answer.errors)[0] ?? answer.message);
        } catch {
            setError('Connexion impossible : la cote est restée inchangée, réessayez.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-semibold">{item.title}</p>
                {editable && present && (
                    <div className="flex items-center gap-2 text-sm">
                        Tout le groupe
                        <Levels label={`Tout le groupe : ${item.title}`} level={null} disabled={busy} onSet={(level) => void mark(level)} />
                    </div>
                )}
            </div>
            {kept && (
                <div role="status" className="flex flex-wrap items-center gap-3 text-sm">
                    <p>{kept.names.length === 1 ? `${kept.names[0]} garde sa cote.` : `Gardent leur cote : ${kept.names.join(', ')}.`}</p>
                    <Button type="button" variant="outline" className="h-11" disabled={busy} onClick={() => void mark(kept.level, undefined, true)}>
                        Mettre {kept.level} à tous
                    </Button>
                </div>
            )}
            <InputError message={error ?? undefined} />
            <ul className="grid gap-1">
                {trainees
                    .filter((t) => t.can)
                    .map((t) => (
                        <li key={t.enrolment_id} className="flex min-h-11 flex-wrap items-center justify-between gap-2 pl-2 text-sm">
                            <span>{t.name}</span>
                            {t.missing.includes(of) ? (
                                <span className="text-muted-foreground">Pas dans sa formation</span>
                            ) : !attended(t) ? (
                                <span className="text-muted-foreground">
                                    {t.status === 'absent' ? 'Absent' : 'Présence à saisir'}
                                    {t.marks[item.key] && ` · ${t.marks[item.key]}`}
                                </span>
                            ) : (
                                <Levels
                                    label={`${t.name} : ${item.title}`}
                                    level={t.marks[item.key] ?? null}
                                    disabled={busy || !editable}
                                    onSet={(level) => void mark(t.marks[item.key] === level ? null : level, t)}
                                />
                            )}
                        </li>
                    ))}
            </ul>
        </div>
    );
}

/** A, ECA, NA: touch targets of 44 px. */
function Levels({ label, level, disabled, onSet }: { label: string; level: string | null; disabled: boolean; onSet: (level: string) => void }) {
    return (
        <div role="group" aria-label={label} className="flex gap-1">
            {LEVELS.map((l) => (
                <Button
                    key={l}
                    type="button"
                    variant={level === l ? 'default' : 'outline'}
                    className="h-11 min-w-12 px-3"
                    aria-pressed={level === l}
                    disabled={disabled}
                    onClick={() => onSet(l)}
                >
                    {l}
                </Button>
            ))}
        </div>
    );
}

/** One trainee's observation: shown on « Ajouter » or when written, saved on leaving the field. */
function Observation({
    seanceId,
    trainee,
    editable,
    onTrainees,
}: {
    seanceId: string;
    trainee: Trainee;
    editable: boolean;
    onTrainees: (t: Trainee[]) => void;
}) {
    const [text, setText] = useState(trainee.observation ?? '');
    const [open, setOpen] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const read = useRef(trainee.observation);
    const typed = useRef(text);
    typed.current = text;
    const busy = useRef(false);
    const id = `observation-${trainee.enrolment_id}`;
    const writable = editable && trainee.can && trainee.locked === null;

    const save = async () => {
        const value = typed.current.trim();
        if (busy.current || !writable || value === (read.current ?? '')) return;
        busy.current = true;
        let again = false;
        try {
            const answer = await sendJson<SeanceBookletData>('PUT', route('seances.booklet.observation', seanceId), {
                dossier_id: trainee.dossier_id,
                person_id: trainee.person_id,
                text: value,
                read: read.current,
            });
            if (answer.ok && answer.data) {
                read.current = value === '' ? null : value;
                setError(null);
                onTrainees(answer.data.trainees);
                again = typed.current.trim() !== value;
            } else setError(answer.errors.text ?? answer.errors.person_id ?? answer.message);
        } catch {
            setError(OFFLINE);
        } finally {
            busy.current = false;
        }
        if (again) void save();
    };
    const saveRef = useRef(save);
    saveRef.current = save;
    useDraft({ dirty: () => writable && typed.current.trim() !== (read.current ?? ''), running: () => busy.current, save });
    useEffect(() => {
        const leaving = (e: BeforeUnloadEvent) => {
            if (typed.current.trim() !== (read.current ?? '')) e.preventDefault();
        };
        window.addEventListener('beforeunload', leaving);

        return () => {
            window.removeEventListener('beforeunload', leaving);
            void saveRef.current();
        };
    }, []);

    return (
        <>
            <div className="flex min-h-11 flex-wrap items-center justify-between gap-2 text-sm">
                <span className="flex flex-wrap items-center gap-2">
                    {writable && (open || read.current) ? <Label htmlFor={id}>{trainee.name}</Label> : trainee.name}
                    {trainee.guest && <Badge variant="secondary">Rattrapage</Badge>}
                    {trainee.status === 'absent' && <Badge variant="outline">Absent</Badge>}
                    {trainee.locked === 'signed' && <Badge variant="outline">Déjà signé</Badge>}
                    {trainee.locked === 'visa' && <Badge variant="outline">Mois visé</Badge>}
                </span>
                {!trainee.can && <span className="text-muted-foreground">Livret hors de votre périmètre</span>}
                {writable && !open && !read.current && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="h-11"
                        onClick={() => setOpen(true)}
                        aria-label={`Ajouter une observation à ${trainee.name}`}
                    >
                        <Plus className="h-4 w-4" />
                        Ajouter
                    </Button>
                )}
            </div>
            {writable && (open || read.current) && (
                <textarea
                    id={id}
                    rows={2}
                    maxLength={500}
                    autoFocus={open}
                    className={textareaClass}
                    value={text}
                    onChange={(e) => {
                        setOpen(true);
                        setText(e.target.value);
                    }}
                    onBlur={() => void save()}
                />
            )}
            {!writable && trainee.observation && <p className="text-sm whitespace-pre-line">{trainee.observation}</p>}
            {error && (
                <div role="alert" className="flex flex-wrap items-center gap-3">
                    <p className="text-destructive text-sm">{error}</p>
                    <Button type="button" variant="outline" className="h-11" onClick={() => void save()}>
                        Réessayer
                    </Button>
                </div>
            )}
        </>
    );
}
