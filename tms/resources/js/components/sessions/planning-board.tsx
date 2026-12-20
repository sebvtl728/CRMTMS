import type { Alert } from '@/components/sessions/session-modules';
import { Button } from '@/components/ui/button';
import { formatDay } from '@/lib/crm';
import { addDays, dayShade, isoWeekday, monthGrid, WEEKDAYS_SHORT, type ClosureRow } from '@/lib/sessions';
import { AlertTriangle, ChevronLeft, ChevronRight, NotebookPen } from 'lucide-react';
import { useMemo, type CSSProperties, type ReactNode } from 'react';

/** A séance of a planning page (PlanningRows). */
export interface PlanningSeance {
    id: string;
    date: string;
    start: string;
    end: string;
    minutes: number;
    duration: string;
    /** color: the session's colour (« #2563eb »), null before it had one. */
    session: { id: string; label: string; cancelled: boolean; href: string | null; color?: string | null };
    module: string;
    trainer: { id: string; label: string } | null;
    room: { id: string; name: string; address: string | null } | null;
    place_text: string | null;
    status: 'planned' | 'cancelled';
    can_attendance: boolean;
    /** A past séance whose booklet (work of the group) is not written yet. */
    booklet_to_fill?: boolean;
    /** Planners only. */
    cancel_reason?: string | null;
    note?: string | null;
    alerts?: Alert[];
    /** A trainee's agenda (IndividualAgenda): his state at this séance. */
    individual?: IndividualState;
}

/** A trainee's state at a séance of his agenda, as IndividualAgenda sends it. */
export interface IndividualState {
    kind: 'normal' | 'exempted' | 'added';
    own_hours: boolean;
    start: string;
    end: string;
    module_exempted: boolean;
    adjustment_id: string | null;
    /** Only to who may change the enrolment. */
    reason: string | null;
    /** Only to who may read attendance. */
    attendance: 'present' | 'partial' | 'absent' | 'excused' | null;
    locked: 'attendance' | 'closed' | 'cancelled' | null;
    session_label: string | null;
}

export const ATTENDANCE_LABELS: Record<NonNullable<IndividualState['attendance']>, string> = {
    present: 'Présent',
    partial: 'Partiel',
    absent: 'Absent',
    excused: 'Excusé',
};

const ATTENDANCE_DOT: Record<NonNullable<IndividualState['attendance']>, string> = {
    present: 'bg-primary',
    partial: 'bg-muted-foreground',
    absent: 'bg-destructive',
    excused: 'border border-muted-foreground',
};

/** The period of a planning page (PlanningPeriod). */
export interface PlanningPeriodData {
    view: 'month' | 'week';
    date: string;
    month: string;
    from: string;
    to: string;
    label: string;
    prev: string;
    next: string;
    today: string;
}

/** Where a séance takes place: its room, else its free place. */
export function seancePlace(s: PlanningSeance): string | null {
    if (s.room) return s.room.address ? `${s.room.name} (${s.room.address})` : s.room.name;

    return s.place_text;
}

/** A séance of a trainee's agenda: his state, never the session's colour. */
function IndividualButton({
    seance,
    state,
    tall,
    selected,
    onOpen,
}: {
    seance: PlanningSeance;
    state: IndividualState;
    tall: boolean;
    selected: boolean;
    onOpen: (s: PlanningSeance) => void;
}) {
    const cancelled = seance.status === 'cancelled' || seance.session.cancelled;
    const title = state.kind === 'added' ? `Rattrapage ${state.session_label ?? ''}`.trim() : seance.module;
    const tone =
        state.kind === 'exempted'
            ? 'bg-muted text-muted-foreground border-l-muted-foreground/40 line-through'
            : state.kind === 'added'
              ? 'border border-dashed border-primary border-l-4 bg-background'
              : 'bg-primary/10 border-l-primary';

    return (
        <button
            type="button"
            onClick={() => onOpen(seance)}
            aria-pressed={selected}
            title={[
                `${state.start}–${state.end}${state.own_hours ? ` (séance ${seance.start}–${seance.end})` : ''}`,
                title,
                state.kind === 'exempted' ? (state.module_exempted ? 'Dispensé du module' : 'Dispensé') : null,
                state.attendance ? ATTENDANCE_LABELS[state.attendance] : null,
                cancelled ? 'Annulée' : null,
            ]
                .filter(Boolean)
                .join('\n')}
            className={`grid w-full grid-cols-[minmax(0,1fr)] overflow-hidden rounded border-l-4 px-1 text-left text-xs hover:brightness-95 ${tone} ${cancelled ? 'line-through opacity-60' : ''} ${selected ? 'ring-primary ring-2' : ''}`}
        >
            <span className="flex min-w-0 items-center gap-1">
                {state.attendance && (
                    <span
                        className={`h-2 w-2 shrink-0 rounded-full ${ATTENDANCE_DOT[state.attendance]}`}
                        aria-label={ATTENDANCE_LABELS[state.attendance]}
                    />
                )}
                <span className="truncate">
                    {state.start}
                    {tall ? `–${state.end}` : ''} {title}
                </span>
            </span>
            {(tall || state.own_hours) && (
                <span className="text-muted-foreground block truncate">
                    {[state.own_hours ? 'ses horaires' : null, tall ? seancePlace(seance) : null].filter(Boolean).join(' · ')}
                </span>
            )}
        </button>
    );
}

function SeanceButton({
    seance,
    tall,
    showTrainer,
    selected = false,
    onOpen,
}: {
    seance: PlanningSeance;
    tall: boolean;
    showTrainer: boolean;
    selected?: boolean;
    onOpen: (s: PlanningSeance) => void;
}) {
    if (seance.individual) return <IndividualButton seance={seance} state={seance.individual} tall={tall} selected={selected} onOpen={onOpen} />;
    const cancelled = seance.status === 'cancelled' || seance.session.cancelled;
    const alerts = seance.alerts ?? [];

    return (
        <button
            type="button"
            onClick={() => onOpen(seance)}
            title={[
                `${seance.start}–${seance.end} · ${seance.session.label}`,
                seance.module,
                showTrainer ? seance.trainer?.label : null,
                seancePlace(seance),
                seance.booklet_to_fill ? 'Livret à compléter' : null,
                cancelled ? 'Annulée' : null,
                ...alerts.map((a) => a.message),
            ]
                .filter(Boolean)
                .join('\n')}
            // The session's colour: a solid edge and a light tint (« 1f » ≈ 12 % opacity), the theme's otherwise.
            style={seance.session.color ? { borderLeftColor: seance.session.color, backgroundColor: `${seance.session.color}1f` } : undefined}
            className={`grid w-full grid-cols-[minmax(0,1fr)] overflow-hidden rounded border-l-4 px-1 text-left text-xs hover:brightness-95 ${seance.session.color ? '' : 'bg-primary/10 hover:bg-primary/20 border-l-blue-500'} ${cancelled ? 'line-through opacity-60' : ''}`}
        >
            <span className="block truncate">
                {alerts.length > 0 && <AlertTriangle className="mr-0.5 inline h-3 w-3 text-amber-600" aria-label="Alertes" />}
                {seance.start}
                {tall ? `–${seance.end}` : ''} {seance.session.label}
            </span>
            {seance.booklet_to_fill && (
                <span className="flex min-w-0 items-center gap-1">
                    <NotebookPen className="h-3 w-3 shrink-0" aria-hidden />
                    <span className="truncate">Livret à compléter</span>
                </span>
            )}
            {tall && (
                <span className="text-muted-foreground block truncate">
                    {[seance.module, showTrainer ? seance.trainer?.label : null, seancePlace(seance)].filter(Boolean).join(' · ')}
                </span>
            )}
        </button>
    );
}

/** A company or placement day of a trainee's agenda: hatched with the muted token. */
export const HATCHED: CSSProperties = {
    backgroundImage: 'repeating-linear-gradient(135deg, transparent 0 6px, var(--muted) 6px 12px)',
};

/**
 * The séances of a period as a month or week grid (weekends, public holidays
 * and closures shaded and labelled), a list of days on a phone. The period
 * is the server's: moving it reloads the page (onNavigate).
 */
export function PlanningBoard({
    period,
    seances,
    holidays,
    closures,
    showTrainer,
    onNavigate,
    onOpen,
    companyDays = [],
    placements = [],
    selectedId = null,
    toolbar,
    legend,
}: {
    period: PlanningPeriodData;
    seances: PlanningSeance[];
    holidays: Record<string, string>;
    closures: ClosureRow[];
    showTrainer: boolean;
    onNavigate: (view: 'month' | 'week', date: string) => void;
    onOpen: (s: PlanningSeance) => void;
    /** A trainee's agenda: his days in the company (hatched). */
    companyDays?: string[];
    /** A trainee's agenda: the placements of his session, at his dates. */
    placements?: { from: string; to: string; label: string }[];
    selectedId?: string | null;
    /** Beside the view switch (a trainee's agenda: its actions). */
    toolbar?: ReactNode;
    /** Replaces the default legend line. */
    legend?: ReactNode;
}) {
    const company = useMemo(() => new Set(companyDays), [companyDays]);
    const dayNote = (day: string): string | null => {
        const placement = placements.find((p) => p.from <= day && p.to >= day);
        if (placement) return `Stage : ${placement.label}`;

        return company.has(day) ? 'Entreprise' : null;
    };
    const byDay = useMemo(() => {
        const days: Record<string, PlanningSeance[]> = {};
        seances.forEach((s) => (days[s.date] ??= []).push(s));

        return days;
    }, [seances]);
    const week = Array.from({ length: 7 }, (_, i) => addDays(period.from, i));
    const visibleDays = (
        period.view === 'month'
            ? monthGrid(period.month)
                  .flat()
                  .filter((d) => d.inMonth)
                  .map((d) => d.day)
            : week
    ).filter((d) => (byDay[d] ?? []).length > 0);

    const cell = (day: string, inMonth: boolean, tall: boolean) => {
        const shade = dayShade(day, holidays, closures);
        const note = shade.label ? null : dayNote(day);

        return (
            <td
                key={day}
                className={`overflow-hidden border-l p-1 align-top first:border-l-0 ${tall ? 'h-56' : 'h-28'} ${shade.off || !inMonth ? 'bg-muted/40' : ''} ${inMonth ? '' : 'text-muted-foreground'}`}
                style={note && inMonth && !shade.off ? HATCHED : undefined}
            >
                <div className="mb-1 flex min-w-0 items-start justify-between gap-1 text-xs">
                    <span className={day === period.today ? 'bg-primary text-primary-foreground rounded px-1 font-semibold' : ''}>
                        {tall ? `${WEEKDAYS_SHORT[isoWeekday(day) - 1]} ${formatDay(day)}` : Number(day.slice(8))}
                    </span>
                    {(shade.label ?? note) && (
                        <span className="text-muted-foreground min-w-0 truncate text-[10px] italic" title={shade.label ?? note ?? undefined}>
                            {shade.label ?? note}
                        </span>
                    )}
                </div>
                <ul className="grid min-w-0 gap-1">
                    {(byDay[day] ?? []).map((s) => (
                        <li key={s.id} className="min-w-0">
                            <SeanceButton seance={s} tall={tall} showTrainer={showTrainer} selected={s.id === selectedId} onOpen={onOpen} />
                        </li>
                    ))}
                </ul>
            </td>
        );
    };

    return (
        <section aria-label="Planning des séances" className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="icon" aria-label="Précédent" onClick={() => onNavigate(period.view, period.prev)}>
                        <ChevronLeft className="h-4 w-4" />
                    </Button>
                    <h2 className="min-w-48 text-center text-sm font-semibold">{period.label}</h2>
                    <Button variant="outline" size="icon" aria-label="Suivant" onClick={() => onNavigate(period.view, period.next)}>
                        <ChevronRight className="h-4 w-4" />
                    </Button>
                    {(period.today < period.from || period.today > period.to) && (
                        <Button variant="ghost" size="sm" onClick={() => onNavigate(period.view, period.today)}>
                            Aujourd'hui
                        </Button>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {toolbar}
                    <div className="flex gap-1" role="group" aria-label="Vue">
                        <Button
                            size="sm"
                            variant={period.view === 'month' ? 'default' : 'outline'}
                            aria-pressed={period.view === 'month'}
                            onClick={() => onNavigate('month', period.date)}
                        >
                            Mois
                        </Button>
                        <Button
                            size="sm"
                            variant={period.view === 'week' ? 'default' : 'outline'}
                            aria-pressed={period.view === 'week'}
                            onClick={() => onNavigate('week', period.date)}
                        >
                            Semaine
                        </Button>
                    </div>
                </div>
            </div>

            <div className="hidden overflow-x-auto rounded-xl border md:block">
                <table className="w-full min-w-[42rem] table-fixed text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            {WEEKDAYS_SHORT.map((d) => (
                                <th key={d} className="px-2 py-1 text-left font-medium">
                                    {d}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {period.view === 'month' ? (
                            monthGrid(period.month).map((w) => (
                                <tr key={w[0].day} className="border-t">
                                    {w.map(({ day, inMonth }) => cell(day, inMonth, false))}
                                </tr>
                            ))
                        ) : (
                            <tr className="border-t">{week.map((day) => cell(day, true, true))}</tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* On a phone: the days holding a séance, one under the other. */}
            <div className="grid gap-3 md:hidden">
                {visibleDays.length === 0 ? (
                    <p className="text-muted-foreground rounded-xl border p-4 text-center text-sm">Aucune séance sur cette période.</p>
                ) : (
                    visibleDays.map((day) => {
                        const shade = dayShade(day, holidays, closures);

                        return (
                            <div key={day} className="rounded-xl border p-3">
                                <h3 className="mb-2 text-sm font-semibold">
                                    {WEEKDAYS_SHORT[isoWeekday(day) - 1]} {formatDay(day)}
                                    {shade.label && <span className="text-muted-foreground ml-2 text-xs font-normal italic">{shade.label}</span>}
                                </h3>
                                <ul className="grid gap-2">
                                    {(byDay[day] ?? []).map((s) => (
                                        <li key={s.id} className="min-w-0">
                                            <SeanceButton seance={s} tall showTrainer={showTrainer} selected={s.id === selectedId} onOpen={onOpen} />
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        );
                    })
                )}
            </div>
            {legend ?? <p className="text-muted-foreground text-xs">Fond grisé : week-end, jour férié ou fermeture · barré : séance annulée.</p>}
        </section>
    );
}
