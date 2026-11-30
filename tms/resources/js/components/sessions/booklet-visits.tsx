import { textareaClass } from '@/components/admissions/booklet-types';
import InputError from '@/components/input-error';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

export interface BookletVisit {
    id: string;
    visited_on: string;
    points: string;
    trainer_user_id: string | null;
    trainer: string | null;
    /** Signed by the tutor or the apprentice: the visit no longer changes. */
    signed: boolean;
    tutor: { at: string; name: string | null } | null;
    trainee: { at: string; name: string | null } | null;
}

type VisitSigner = 'tutor' | 'trainee';

const VISIT_SIGNERS: { key: VisitSigner; label: string; ask: string }[] = [
    { key: 'tutor', label: 'Tuteur', ask: 'Faire signer le tuteur' },
    { key: 'trainee', label: 'Apprenti', ask: "Faire signer l'apprenti" },
];

/** The tutor or the apprentice signs the visit by hand on this screen (« signé sur place »). */
function VisitSignature({ ids, visit, signer }: { ids: [string, string]; visit: BookletVisit; signer: (typeof VISIT_SIGNERS)[number] }) {
    const bag = `visit-${visit.id}-${signer.key}`;
    const errors = ((usePage().props.errors as Record<string, unknown>)[bag] ?? {}) as Record<string, string | undefined>;
    const [open, setOpen] = useState(false);
    const [drawing, setDrawing] = useState('');
    const [busy, setBusy] = useState(false);
    const signed = visit[signer.key];

    if (signed) {
        return (
            <p className="text-muted-foreground text-xs">
                {signer.label} : signé sur place le {signed.at}
                {signed.name ? ` par ${signed.name}` : ''}
            </p>
        );
    }
    if (!open) {
        return (
            <div className="flex flex-wrap items-center gap-2 text-xs">
                <span className="text-muted-foreground">{signer.label} : non signé</span>
                <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                    {signer.ask}
                </Button>
            </div>
        );
    }

    return (
        <div className="flex max-w-xl flex-col gap-2">
            <label htmlFor={`visit-drawing-${visit.id}-${signer.key}`} className="text-sm font-medium">
                Signature {signer.key === 'tutor' ? 'du tuteur' : "de l'apprenti"}
            </label>
            <SignaturePad id={`visit-drawing-${visit.id}-${signer.key}`} onChange={setDrawing} invalid={!!errors.drawing} />
            <InputError message={errors.drawing} />
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    disabled={busy || drawing === ''}
                    onClick={() =>
                        router.post(
                            route('sessions.booklets.company.visits.sign', [...ids, visit.id, signer.key]),
                            { drawing },
                            { preserveScroll: true, errorBag: bag, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                        )
                    }
                >
                    Enregistrer la signature
                </Button>
                <Button size="sm" variant="ghost" disabled={busy} onClick={() => setOpen(false)}>
                    Annuler
                </Button>
            </div>
        </div>
    );
}

function VisitForm({ ids, visit, onDone }: { ids: [string, string]; visit: BookletVisit | null; onDone: () => void }) {
    const { data, setData, post, put, processing, errors } = useForm({ visited_on: visit?.visited_on ?? '', points: visit?.points ?? '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (visit) {
            put(route('sessions.booklets.company.visits.update', [...ids, visit.id]), options);
        } else {
            post(route('sessions.booklets.company.visits.store', ids), options);
        }
    };

    return (
        <form onSubmit={submit} className="grid max-w-2xl gap-3 rounded-md border p-3">
            <div className="grid max-w-48 gap-2">
                <Label htmlFor="visit_date">Date de la visite *</Label>
                <Input id="visit_date" type="date" value={data.visited_on} onChange={(e) => setData('visited_on', e.target.value)} />
                <InputError message={errors.visited_on} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="visit_points">Points abordés *</Label>
                <textarea
                    id="visit_points"
                    rows={4}
                    maxLength={3000}
                    className={textareaClass}
                    value={data.points}
                    onChange={(e) => setData('points', e.target.value)}
                />
                <InputError message={errors.points} />
            </div>
            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    Enregistrer
                </Button>
                <Button type="button" variant="outline" onClick={onDone}>
                    Annuler
                </Button>
            </div>
        </form>
    );
}

/**
 * The trainer's company visits of an apprentice (written by whoever follows the booklet; read only once the contract is gone),
 * signed on site on this screen by the tutor and the apprentice: a signed visit no longer changes.
 */
export function BookletVisits({ ids, visits, editable }: { ids: [string, string]; visits: BookletVisit[]; editable: boolean }) {
    const [editing, setEditing] = useState<BookletVisit | 'new' | null>(null);
    const day = (d: string) => d.split('-').reverse().join('/');

    return (
        <div className="flex flex-col gap-4">
            {editable && editing === null && (
                <div>
                    <Button onClick={() => setEditing('new')}>Ajouter une visite</Button>
                </div>
            )}
            {editable && editing !== null && <VisitForm ids={ids} visit={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
            {visits.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucune visite saisie.</p>
            ) : (
                <ul className="flex flex-col gap-2">
                    {visits.map((v) => (
                        <li key={v.id} className="rounded-md border p-3 text-sm">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-medium">
                                    {day(v.visited_on)}
                                    {v.trainer && <span className="text-muted-foreground font-normal"> - {v.trainer}</span>}
                                </span>
                                {editable && !v.signed && (
                                    <span className="flex gap-1">
                                        <Button size="sm" variant="ghost" aria-label="Modifier la visite" onClick={() => setEditing(v)}>
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            aria-label="Supprimer la visite"
                                            onClick={() =>
                                                window.confirm(`Supprimer la visite du ${day(v.visited_on)} ?`) &&
                                                router.delete(route('sessions.booklets.company.visits.destroy', [...ids, v.id]), {
                                                    preserveScroll: true,
                                                })
                                            }
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </span>
                                )}
                            </div>
                            <p className="mt-1 whitespace-pre-line">{v.points}</p>
                            <div className="mt-2 flex flex-col gap-2 border-t pt-2">
                                {VISIT_SIGNERS.map((s) =>
                                    editable || v[s.key] ? (
                                        <VisitSignature key={`${s.key}-${v[s.key]?.at ?? ''}`} ids={ids} visit={v} signer={s} />
                                    ) : null,
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
