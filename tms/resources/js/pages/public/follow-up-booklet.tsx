import { textareaClass } from '@/components/admissions/booklet-types';
import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { CodeSignature } from '@/components/public/code-signature';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { sendJson } from '@/lib/sessions';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface GridType {
    title: string;
    competences: { title: string; skills: { key: string; title: string; level: string | null }[] }[];
}

interface Props {
    state: 'open' | 'invalid';
    signer?: 'trainee' | 'tutor';
    /** « Votre stage chez … du … au … » (trainee), « Stage de Léa D. chez … » (tutor). */
    heading?: string;
    placement?: string;
    organisme?: string;
    trainee?: string;
    training?: string | null;
    expires_on?: string;
    missions?: string | null;
    appreciation?: string | null;
    grid?: GridType[] | null;
    save_url?: string;
    code_url?: string;
    sign_url?: string;
}

/** What is waiting to be saved: the trainee's activities, the tutor's appreciation and marks. */
interface Pending {
    missions?: string;
    appreciation?: string;
    marks?: { key: string; level: string }[];
}

const LEVELS = ['A', 'ECA', 'NA'] as const;
const MAX_TEXT = 5000;

function Shell({ title, subtitle, children }: { title: string; subtitle?: string; children: React.ReactNode }) {
    return (
        <div className="bg-background min-h-svh px-4 py-6">
            <Head title={title} />
            <main className="mx-auto flex w-full max-w-3xl flex-col gap-6">
                <header className="flex items-center gap-3">
                    <AppLogoIcon className="size-8 fill-current" />
                    <div>
                        <h1 className="text-xl font-semibold">{title}</h1>
                        {subtitle && <p className="text-muted-foreground text-sm">{subtitle}</p>}
                    </div>
                </header>
                {children}
            </main>
        </div>
    );
}

export default function PublicFollowUpBooklet(props: Props) {
    if (props.state !== 'open') {
        return (
            <Shell title="Livret de stage">
                <p className="rounded-md border p-4 text-sm">
                    Ce lien n'est pas valable : il a expiré, la page a déjà été signée ou le lien a été renouvelé.
                </p>
            </Shell>
        );
    }
    return <OpenBooklet {...props} />;
}

/** Puts what is newer ($since) over what could not be saved ($body): nothing typed is lost. */
function mergePending(body: Pending, since: Pending): Pending {
    return { ...body, ...since, marks: [...(body.marks ?? []), ...(since.marks ?? [])] };
}

function OpenBooklet({
    signer,
    heading,
    placement,
    organisme,
    trainee,
    training,
    expires_on,
    missions: initialMissions,
    appreciation: initialAppreciation,
    grid,
    save_url,
    code_url,
    sign_url,
}: Props) {
    const isTutor = signer === 'tutor';
    const [activities, setActivities] = useState(initialMissions ?? '');
    const [appreciation, setAppreciation] = useState(initialAppreciation ?? '');
    const [marks, setMarks] = useState<Record<string, string | null>>(
        Object.fromEntries((grid ?? []).flatMap((t) => t.competences.flatMap((c) => c.skills.map((s) => [s.key, s.level])))),
    );
    const [saved, setSaved] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [codeSent, setCodeSent] = useState(false);
    const [code, setCode] = useState('');
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});
    const [done, setDone] = useState(false);
    const pending = useRef<Pending | null>(null);

    const merge = (patch: Pending) => {
        pending.current = mergePending(pending.current ?? {}, patch);
        setSaved('idle');
    };

    // Sends what was typed; false (and kept to send again) when it could not be saved.
    const save = async (): Promise<boolean> => {
        const body = pending.current;
        if (!body || !save_url) return true;
        pending.current = null;
        setSaved('saving');
        let answer;
        try {
            answer = await sendJson('POST', save_url, body);
        } catch {
            pending.current = mergePending(body, pending.current ?? {});
            setSaved('error');
            return false;
        }
        if (answer.status === 404) {
            router.reload();
            return false;
        }
        if (answer.ok) {
            setSaved('saved');
            setErrors({});
            return true;
        }
        // An unknown skill (the grid changed meanwhile) would fail every time: those marks are dropped, the texts kept.
        const marksRefused = answer.status === 422 && Object.keys(answer.errors).some((k) => k === 'key' || k === 'level' || k.startsWith('marks'));
        pending.current = mergePending(marksRefused ? { ...body, marks: [] } : body, pending.current ?? {});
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
            const answer = await sendJson('POST', sign_url, { code, drawing });
            if (answer.ok) setDone(true);
            else if (answer.status === 404) router.reload();
            else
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

    const title = 'Livret de stage';
    const subtitle = [organisme, isTutor ? `stagiaire : ${trainee}` : trainee, placement, training].filter(Boolean).join(' · ');

    if (done) {
        return (
            <Shell title={title} subtitle={subtitle}>
                <p className="flex items-center gap-2 rounded-md border p-4 text-sm" role="status">
                    <CheckCircle2 className="h-5 w-5 text-green-600" />
                    {isTutor
                        ? 'Merci, votre appréciation est signée.'
                        : 'Merci, votre livret de stage est signé. Votre tuteur va recevoir son lien pour donner son appréciation.'}
                </p>
            </Shell>
        );
    }

    return (
        <Shell title={title} subtitle={subtitle}>
            <h2 className="text-lg font-semibold">{heading}</h2>
            <p className="text-sm">
                {isTutor
                    ? 'Lisez les activités décrites par le stagiaire, donnez votre appréciation, évaluez ses compétences pendant le stage, puis signez.'
                    : 'Décrivez les activités que vous avez menées pendant le stage : tâches réalisées, responsabilités confiées, ce que vous avez appris. Puis signez.'}{' '}
                Ce lien est valable jusqu'au {expires_on}. Ce que vous écrivez est enregistré au fur et à mesure.
            </p>

            <section className="flex flex-col gap-3 rounded-md border p-4">
                {isTutor ? (
                    <>
                        <h3 className="font-semibold">Activités décrites par le stagiaire</h3>
                        <p className="text-sm whitespace-pre-line">{activities || <span className="text-muted-foreground">rien de saisi</span>}</p>
                        <Label htmlFor="appreciation">Votre appréciation</Label>
                        <textarea
                            id="appreciation"
                            rows={6}
                            maxLength={MAX_TEXT}
                            className={textareaClass}
                            value={appreciation}
                            onChange={(e) => {
                                setAppreciation(e.target.value);
                                merge({ appreciation: e.target.value });
                            }}
                            onBlur={() => void save()}
                        />
                        <InputError message={errors.appreciation} />
                    </>
                ) : (
                    <>
                        <Label htmlFor="missions">Vos activités pendant le stage</Label>
                        <textarea
                            id="missions"
                            rows={8}
                            maxLength={MAX_TEXT}
                            className={textareaClass}
                            value={activities}
                            onChange={(e) => {
                                setActivities(e.target.value);
                                merge({ missions: e.target.value });
                            }}
                            onBlur={() => void save()}
                        />
                        <InputError message={errors.missions} />
                    </>
                )}
            </section>

            {isTutor && grid && grid.length > 0 && (
                <section className="flex flex-col gap-3 rounded-md border p-4">
                    <h3 className="font-semibold">Compétences pendant le stage</h3>
                    <p className="text-muted-foreground text-sm">A : acquis - ECA : en cours d'acquisition - NA : non acquis.</p>
                    {grid.map((t, i) => (
                        <div key={i} className="flex flex-col gap-2">
                            <h4 className="text-sm font-semibold">
                                Activité type {i + 1} - {t.title}
                            </h4>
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
                signLabel={isTutor ? 'Signer le livret de stage' : 'Signer mon livret de stage'}
                onCode={setCode}
                onDrawing={setDrawing}
                onAskCode={askCode}
                onSign={sign}
            />
        </Shell>
    );
}
