import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/crm';
import { router, usePage } from '@inertiajs/react';
import { Download, Eye, PenLine } from 'lucide-react';
import { useState } from 'react';

export interface OnlineAttemptView {
    id: string;
    title: string;
    version: number;
    started_at: string;
    submitted_at: string | null;
    minutes: number | null;
    auto_score: number | null;
    score: number | null;
    /** Automatic points plus the scores given by hand so far. */
    graded_score: number;
    max_score: number;
    exits: number;
    blocked_pastes: number;
    pending: string[];
    can_grade: boolean;
    sections: {
        title: string;
        questions: {
            id: string;
            label: string;
            type: string;
            points: number;
            given: string | null;
            right: string | null;
            earned: number | null;
            manual: boolean;
            /** Answered in the candidate's own words (short or long text): shown in the grading window. */
            written: boolean;
        }[];
    }[];
}

/**
 * The candidate's online test on the candidature, kept short: score, dates,
 * traces; « Aperçu du PDF » opens the copy in a new tab, then « Télécharger »
 * appears; « Corriger » opens the hand grading of the open questions.
 */
export function OnlineAttemptPanel({ candidatureId, attempt }: { candidatureId: string; attempt: OnlineAttemptView }) {
    const [previewed, setPreviewed] = useState(false);
    const [grading, setGrading] = useState(false);
    const pdf = `/admissions/candidatures/${candidatureId}/online-attempts/${attempt.id}/pdf`;
    // Every written answer, by section: graded when it has points, read only otherwise.
    const written = attempt.sections
        .map((s) => ({ title: s.title, questions: s.questions.filter((q) => q.written) }))
        .filter((s) => s.questions.length > 0);

    if (attempt.submitted_at === null) {
        return (
            <p className="rounded-md border p-2 text-sm">
                Test en ligne « {attempt.title} » commencé le {formatDate(attempt.started_at)} : en cours.
            </p>
        );
    }

    return (
        <div className="grid gap-2 rounded-md border p-3 text-sm">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <strong>
                    {attempt.title} (version {attempt.version})
                </strong>
                <span className="text-lg font-semibold">
                    {attempt.score !== null
                        ? `${attempt.score} / ${attempt.max_score}`
                        : `${attempt.graded_score} / ${attempt.max_score} (${attempt.pending.length} à noter)`}
                </span>
            </div>
            <p className="text-muted-foreground text-xs">
                Envoyé le {formatDate(attempt.submitted_at)} · {attempt.minutes} min ·{' '}
                <span className={attempt.exits > 0 ? 'font-medium text-amber-700' : ''}>
                    {attempt.exits} sortie{attempt.exits > 1 ? 's' : ''} de la page
                </span>{' '}
                · {attempt.blocked_pastes} collage{attempt.blocked_pastes > 1 ? 's' : ''} bloqué{attempt.blocked_pastes > 1 ? 's' : ''}
            </p>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => (window.open(`${pdf}?apercu=1`, '_blank', 'noopener'), setPreviewed(true))}
                >
                    <Eye className="h-4 w-4" />
                    Aperçu du PDF
                </Button>
                {previewed && (
                    <Button asChild size="sm" variant="outline">
                        <a href={pdf}>
                            <Download className="h-4 w-4" />
                            Télécharger
                        </a>
                    </Button>
                )}
                {attempt.can_grade && written.length > 0 && (
                    <Button type="button" size="sm" onClick={() => setGrading(true)}>
                        <PenLine className="h-4 w-4" />
                        {attempt.pending.length > 0 ? `Corriger (${attempt.pending.length} à noter)` : 'Revoir la correction'}
                    </Button>
                )}
            </div>
            {grading && <GradeDialog candidatureId={candidatureId} attempt={attempt} sections={written} onClose={() => setGrading(false)} />}
        </div>
    );
}

/**
 * The written answers by section: the candidate's answer, and the score (0 to
 * the question's points) for a question with points; « non notée » otherwise.
 */
function GradeDialog({
    candidatureId,
    attempt,
    sections,
    onClose,
}: {
    candidatureId: string;
    attempt: OnlineAttemptView;
    sections: OnlineAttemptView['sections'];
    onClose: () => void;
}) {
    const questions = sections.flatMap((s) => s.questions.filter((q) => q.manual));
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [scores, setScores] = useState<Record<string, string>>(() =>
        Object.fromEntries(questions.filter((q) => q.earned !== null).map((q) => [q.id, String(q.earned)])),
    );
    const [saving, setSaving] = useState(false);

    const save = () => {
        setSaving(true);
        router.put(
            `/admissions/candidatures/${candidatureId}/online-attempts/${attempt.id}/grades`,
            {
                scores: Object.fromEntries(
                    Object.entries(scores)
                        .filter(([, v]) => v !== '')
                        .map(([k, v]) => [k, Number(v)]),
                ),
            },
            { preserveScroll: true, onSuccess: () => onClose(), onFinish: () => setSaving(false) },
        );
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            {/* Header and buttons stay put; the answers scroll between them, however many there are. */}
            <DialogContent className="flex max-h-[85vh] flex-col sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Corriger les réponses rédigées</DialogTitle>
                    <DialogDescription>
                        {questions.length > 0
                            ? 'Notez chaque réponse de 0 au barème de la question ; la note finale se calcule quand tout est noté. Les questions sans barème se lisent seulement.'
                            : "Aucune de ces questions n'a de barème : les réponses se lisent seulement."}
                    </DialogDescription>
                </DialogHeader>
                <div
                    className="-mx-2 grid min-h-0 flex-1 gap-4 overflow-y-auto overscroll-contain px-2 text-sm"
                    aria-label="Réponses rédigées"
                    role="region"
                >
                    {sections.map((section, i) => (
                        <section key={i} className="grid gap-2" aria-label={section.title}>
                            <h3 className="font-semibold">{section.title}</h3>
                            <ul className="grid gap-3">
                                {section.questions.map((q) => (
                                    <li key={q.id} className="grid gap-1 rounded border p-2">
                                        <span className="font-medium">{q.label}</span>
                                        <span className="bg-muted/40 rounded p-2 break-words whitespace-pre-line">
                                            {q.given ?? <em className="text-muted-foreground">sans réponse</em>}
                                        </span>
                                        {q.manual ? (
                                            <span className="flex items-center gap-2 text-xs">
                                                Note
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    max={q.points}
                                                    className="h-7 w-20"
                                                    aria-label={`Note de « ${q.label} »`}
                                                    value={scores[q.id] ?? ''}
                                                    onChange={(e) => setScores({ ...scores, [q.id]: e.target.value })}
                                                />
                                                / {q.points}
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground text-xs">non notée</span>
                                        )}
                                        <InputError message={errors[`scores.${q.id}`]} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        {questions.length > 0 ? 'Annuler' : 'Fermer'}
                    </Button>
                    {questions.length > 0 && (
                        <Button type="button" onClick={save} disabled={saving}>
                            Enregistrer la correction
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
