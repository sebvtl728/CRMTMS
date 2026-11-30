import InputError from '@/components/input-error';
import { ATTENDANCE_LABELS, seancePlace, type PlanningSeance } from '@/components/sessions/planning-board';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDay } from '@/lib/crm';
import { isoWeekday } from '@/lib/sessions';
import { X } from 'lucide-react';
import { useState } from 'react';

const LOCKED: Record<string, string> = {
    attendance:
        'Présence ou signature déjà saisie : effacez-la d’abord pour le dispenser. Ses horaires restent modifiables (sa présence passera « à revoir »).',
    closed: 'Mois clôturé : son planning ne change plus.',
    cancelled: 'Séance annulée.',
};

/** ISO week number of a « Y-m-d » day. */
export function isoWeek(day: string): number {
    const date = new Date(`${day}T12:00:00Z`);
    date.setUTCDate(date.getUTCDate() + 4 - isoWeekday(day));
    const yearStart = new Date(Date.UTC(date.getUTCFullYear(), 0, 1));

    return Math.ceil(((date.getTime() - yearStart.getTime()) / 86400000 + 1) / 7);
}

/** What a panel action asks the agenda to write. */
export type PanelAction =
    | { kind: 'exempt'; span: 'seance' | 'day' | 'week'; reason: string }
    | { kind: 'unexempt'; span: 'seance' | 'day' | 'week' }
    | { kind: 'hours'; start: string; end: string; pause: number }
    | { kind: 'clear_hours' }
    | { kind: 'remove_added' };

/**
 * The panel of one séance of a trainee's agenda: what it is, his state,
 * and the changes he may get (only to who may change the enrolment).
 */
export function SeancePanel({
    seance,
    canEdit,
    busy,
    errors,
    onAct,
    onClose,
}: {
    seance: PlanningSeance;
    canEdit: boolean;
    busy: boolean;
    errors: Record<string, string>;
    onAct: (action: PanelAction) => void;
    onClose: () => void;
}) {
    const state = seance.individual!;
    const [reason, setReason] = useState('');
    const [hours, setHours] = useState<{ start: string; end: string; pause: string } | null>(null);
    const week = isoWeek(seance.date);
    const locked = state.locked;
    const editable = canEdit && locked === null;
    // His hours change over an entered attendance (it goes « à revoir »), never in a closed month nor on a cancelled séance.
    const hoursEditable = canEdit && (locked === null || locked === 'attendance') && state.kind !== 'exempted';

    return (
        <aside aria-label="Séance" className="grid content-start gap-3 rounded-xl border p-4 text-sm">
            <div className="flex items-start justify-between gap-2">
                <div>
                    <p className="text-muted-foreground">{formatDay(seance.date)}</p>
                    <h3 className="text-base font-semibold">
                        {state.start} – {state.end}
                        {state.own_hours && (
                            <span className="text-muted-foreground text-sm font-normal">
                                {' '}
                                (séance {seance.start} – {seance.end})
                            </span>
                        )}
                    </h3>
                    <p className="text-muted-foreground">
                        {[
                            state.kind === 'added' ? `Rattrapage ${state.session_label ?? ''}` : null,
                            seance.module,
                            seancePlace(seance),
                            seance.trainer?.label,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                <Button variant="ghost" size="icon" aria-label="Fermer" onClick={onClose}>
                    <X className="h-4 w-4" />
                </Button>
            </div>

            <dl className="divide-y border-y">
                <div className="flex justify-between py-2">
                    <dt>Son planning</dt>
                    <dd>
                        {state.kind === 'exempted'
                            ? state.module_exempted
                                ? 'Dispensé du module'
                                : 'Dispensé'
                            : state.kind === 'added'
                              ? 'Séance ajoutée'
                              : state.own_hours
                                ? 'Ses horaires'
                                : 'Attendu'}
                    </dd>
                </div>
                {state.reason && (
                    <div className="flex justify-between gap-2 py-2">
                        <dt>Motif</dt>
                        <dd className="text-right">{state.reason}</dd>
                    </div>
                )}
                {state.attendance && (
                    <div className="flex justify-between py-2">
                        <dt>Présence</dt>
                        <dd>{ATTENDANCE_LABELS[state.attendance]}</dd>
                    </div>
                )}
            </dl>

            {canEdit && locked && <p className="text-muted-foreground">{LOCKED[locked]}</p>}

            {hoursEditable && hours && (
                <div className="grid gap-2 rounded-lg border p-3">
                    <p className="font-medium">Ses horaires (dans ceux de la séance)</p>
                    <div className="grid grid-cols-3 gap-2">
                        <div className="grid gap-1">
                            <Label htmlFor="own_start">Arrivée</Label>
                            <Input id="own_start" type="time" value={hours.start} onChange={(e) => setHours({ ...hours, start: e.target.value })} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="own_end">Départ</Label>
                            <Input id="own_end" type="time" value={hours.end} onChange={(e) => setHours({ ...hours, end: e.target.value })} />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="own_pause">Pause (min)</Label>
                            <Input
                                id="own_pause"
                                inputMode="numeric"
                                value={hours.pause}
                                onChange={(e) => setHours({ ...hours, pause: e.target.value })}
                            />
                        </div>
                    </div>
                    <InputError message={errors.starts_at ?? errors.ends_at ?? errors.break_minutes} />
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" size="sm" onClick={() => setHours(null)}>
                            Retour
                        </Button>
                        <Button
                            size="sm"
                            disabled={busy}
                            onClick={() => onAct({ kind: 'hours', start: hours.start, end: hours.end, pause: Number(hours.pause || 0) })}
                        >
                            Enregistrer
                        </Button>
                    </div>
                </div>
            )}

            {hoursEditable && !hours && (
                <div className="grid gap-2">
                    <Button
                        variant="outline"
                        className="justify-start"
                        disabled={busy}
                        onClick={() => setHours({ start: state.start, end: state.end, pause: '0' })}
                    >
                        Changer ses horaires (arrivée, départ)
                    </Button>
                    {state.own_hours && (
                        <Button variant="outline" className="justify-start" disabled={busy} onClick={() => onAct({ kind: 'clear_hours' })}>
                            Revenir aux horaires de la séance
                        </Button>
                    )}
                    {editable && state.kind === 'added' && (
                        <Button variant="outline" className="justify-start" disabled={busy} onClick={() => onAct({ kind: 'remove_added' })}>
                            Retirer ce rattrapage
                        </Button>
                    )}
                    {state.kind === 'normal' && (
                        <>
                            <div className="grid gap-1">
                                <Label htmlFor="exempt_reason">Motif de la dispense (facultatif)</Label>
                                <Input id="exempt_reason" value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} />
                                <InputError message={errors.reason} />
                            </div>
                            {editable && (
                                <Button
                                    variant="outline"
                                    className="justify-start"
                                    disabled={busy}
                                    onClick={() => onAct({ kind: 'exempt', span: 'seance', reason })}
                                >
                                    Dispenser de cette séance
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                className="justify-start"
                                disabled={busy}
                                onClick={() => onAct({ kind: 'exempt', span: 'day', reason })}
                            >
                                Dispenser de toute la journée
                            </Button>
                            <Button
                                variant="outline"
                                className="justify-start"
                                disabled={busy}
                                onClick={() => onAct({ kind: 'exempt', span: 'week', reason })}
                            >
                                Dispenser de toute la semaine {week}
                            </Button>
                        </>
                    )}
                </div>
            )}

            {canEdit && state.kind === 'exempted' && !state.module_exempted && locked !== 'cancelled' && (
                <div className="grid gap-2">
                    {locked === null && (
                        <Button
                            variant="outline"
                            className="justify-start"
                            disabled={busy}
                            onClick={() => onAct({ kind: 'unexempt', span: 'seance' })}
                        >
                            Annuler la dispense de cette séance
                        </Button>
                    )}
                    <Button variant="outline" className="justify-start" disabled={busy} onClick={() => onAct({ kind: 'unexempt', span: 'day' })}>
                        Annuler les dispenses de la journée
                    </Button>
                    <Button variant="outline" className="justify-start" disabled={busy} onClick={() => onAct({ kind: 'unexempt', span: 'week' })}>
                        Annuler les dispenses de la semaine {week}
                    </Button>
                </div>
            )}
            {canEdit && state.module_exempted && (
                <p className="text-muted-foreground">Dispensé de tout le module : annulez-le par « Dispenser d’un module ».</p>
            )}
            <InputError message={errors.seance_ids ?? errors.span ?? errors.date} />
        </aside>
    );
}
