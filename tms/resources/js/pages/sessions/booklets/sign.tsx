import InputError from '@/components/input-error';
import { textareaClass, WEEKS, type Weeks } from '@/components/sessions/booklet-types';
import { JournalRows, PendingNotice, type MonthJournal } from '@/components/sessions/journal-rows';
import { OFFLINE, SignInTurn, type Waiting } from '@/components/sessions/sign-in-turn';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { sendJson } from '@/lib/sessions';
import { LoaderCircle, PenLine } from 'lucide-react';
import { useState } from 'react';

interface Month {
    journal: MonthJournal;
    trainer: Weeks;
    entries: Weeks;
}

interface Props {
    session: { id: string; label: string };
    month: string;
    month_label: string;
    back: string;
    waiting: Waiting[];
}

/** « Faire signer à la suite » the month of a group. */
export default function SignMonthInTurn({ session, month, month_label, back, waiting }: Props) {
    return (
        <SignInTurn<Month>
            title={`Signer ${month_label.toLowerCase()}`}
            subtitle={session.label}
            waiting={waiting}
            load={(p) => sendJson<Month>('GET', route('sessions.booklets.group.month', [session.id, month, p.dossier_id, p.person_id]))}
            thanksLabel="Merci, votre page est signée."
            doneLabel={(n) => (n === 1 ? '1 page signée.' : `${n} pages signées.`)}
            back={{ href: back, label: 'Retour au visa du mois' }}
        >
            {({ person, data, reread, next }) => (
                <Page
                    key={`${person.dossier_id}-${person.person_id}`}
                    person={person}
                    data={data}
                    monthLabel={month_label}
                    url={route('sessions.booklets.group.sign', [session.id, month, person.dossier_id, person.person_id])}
                    onReread={reread}
                    onNext={next}
                />
            )}
        </SignInTurn>
    );
}

function Page({
    person,
    data,
    monthLabel,
    url,
    onReread,
    onNext,
}: {
    person: Waiting;
    data: Month;
    monthLabel: string;
    url: string;
    onReread: () => Promise<void>;
    onNext: (signed: boolean) => void;
}) {
    const [entries, setEntries] = useState(data.entries);
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});

    const sign = async () => {
        setBusy(true);
        try {
            const answer = await sendJson('POST', url, { entries, drawing, fingerprint: data.journal.fingerprint });
            if (answer.ok) {
                onNext(true);

                return;
            }
            // The month changed meanwhile: shown again, what was typed stays.
            if (answer.status === 409) await onReread();
            setErrors({ ...answer.errors, general: Object.keys(answer.errors).length > 0 ? undefined : (answer.message ?? undefined) });
        } catch {
            setErrors({ general: OFFLINE });
        }
        setBusy(false);
    };

    return (
        <>
            <h2 className="text-lg font-semibold">{person.name}</h2>
            <section className="flex flex-col gap-3" aria-labelledby="seances_title">
                <h3 id="seances_title" className="font-semibold">
                    Vos séances de {monthLabel.toLowerCase()}
                </h3>
                {data.journal.rows.length === 0 && <p className="text-muted-foreground text-sm">Aucune séance écrite ce mois-ci.</p>}
                <JournalRows rows={data.journal.rows} label={`Séances de ${monthLabel}`} />
                {WEEKS.filter((w) => data.trainer[w.key]).map((w) => (
                    <p key={w.key} className="text-sm whitespace-pre-line">
                        <span className="text-muted-foreground">Formateur, {w.label.toLowerCase()} : </span>
                        {data.trainer[w.key]}
                    </p>
                ))}
                <PendingNotice journal={data.journal} month={monthLabel} />
            </section>
            <details open={WEEKS.some((w) => data.entries[w.key])} className="rounded-md border p-4">
                <summary className="cursor-pointer text-sm">Ce que je veux ajouter (facultatif)</summary>
                <div className="mt-3 grid gap-3">
                    {WEEKS.map((w) => (
                        <div key={w.key} className="grid gap-1">
                            <Label htmlFor={`entry-${w.key}`}>{w.label}</Label>
                            <textarea
                                id={`entry-${w.key}`}
                                rows={2}
                                maxLength={2000}
                                className={textareaClass}
                                value={entries[w.key] ?? ''}
                                onChange={(e) => setEntries({ ...entries, [w.key]: e.target.value })}
                            />
                            <InputError message={errors[`entries.${w.key}`]} />
                        </div>
                    ))}
                </div>
            </details>
            <section className="flex flex-col gap-3 rounded-md border p-4">
                <h3 className="font-semibold">Signer</h3>
                <SignaturePad id="drawing" onChange={setDrawing} invalid={!!errors.drawing} />
                <InputError message={errors.drawing ?? errors.general} />
                <div className="flex flex-wrap gap-2">
                    <Button className="h-11" disabled={busy || drawing === ''} onClick={() => void sign()}>
                        {busy ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <PenLine className="h-4 w-4" />}
                        Signer ma page
                    </Button>
                    <Button className="h-11" variant="outline" disabled={busy} onClick={() => onNext(false)}>
                        Pas maintenant
                    </Button>
                </div>
            </section>
        </>
    );
}
