import type { PlanningRecapData, RecapItem, SeanceRow, SessionPlanning } from '@/components/sessions/session-modules';
import { Button } from '@/components/ui/button';
import { formatDay } from '@/lib/crm';
import { formatMinutes } from '@/lib/finance';
import { router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import { useState } from 'react';

/** Items of a point shown before « + N autres ». */
const SHOWN = 4;

const seancesLabel = (n: number) => `${n} séance${n > 1 ? 's' : ''}`;

/**
 * Over the calendar of a session: what the shown week or month holds, the
 * whole session against its hours and dates, and the points that look like a
 * wrong date, each leading to its day. Hours and rules come from the server
 * (Sessions\Planning\PlanningRecap).
 */
export function PlanningRecap({
    recap,
    end,
    canAlign,
    seances,
    session,
    period,
    onGo,
}: {
    recap: PlanningRecapData;
    end: SessionPlanning['end'];
    canAlign: boolean;
    seances: SeanceRow[];
    session: { id: string; starts_on: string; ends_on: string };
    period: { label: 'Ce mois' | 'Cette semaine'; from: string; to: string };
    onGo: (item: { date: string; end: string }) => void;
}) {
    const [open, setOpen] = useState<string[]>([]);
    const [aligning, setAligning] = useState(false);
    const shown = seances.filter((s) => s.status === 'planned' && s.date >= period.from && s.date <= period.to);
    const minutes = shown.reduce((sum, s) => sum + s.minutes, 0);
    const total = recap.points.reduce((sum, p) => sum + p.items.length, 0);
    const here = recap.points
        .filter((p) => p.type !== 'hours')
        .flatMap((p) => p.items)
        .filter((i) => i.date !== null && i.end !== null && i.date <= period.to && i.end >= period.from).length;

    const item = (i: RecapItem) =>
        i.date !== null && i.end !== null ? (
            <Button
                type="button"
                variant="link"
                className="h-auto min-h-11 px-0 py-1 text-left whitespace-normal"
                onClick={() => onGo({ date: i.date!, end: i.end! })}
            >
                {i.text}
            </Button>
        ) : (
            <span className="flex min-h-11 items-center">{i.text}</span>
        );

    return (
        <section aria-label="Récapitulatif du planning" className="grid gap-2 rounded-xl border p-3 text-sm">
            <dl className="grid gap-1 sm:grid-cols-[8rem_1fr]">
                <dt className="text-muted-foreground">{period.label}</dt>
                <dd>{shown.length === 0 ? 'Aucune séance' : `${seancesLabel(shown.length)} · ${formatMinutes(minutes)}`}</dd>
                <dt className="text-muted-foreground">Toute la session</dt>
                <dd>
                    {seancesLabel(recap.seances)} · {recap.scheduled} planifiées sur {recap.planned} prévues
                </dd>
                <dt className="text-muted-foreground">Dates</dt>
                <dd>
                    Séances du {formatDay(recap.first)} au {formatDay(recap.last)} · session du {formatDay(session.starts_on)} au{' '}
                    {formatDay(session.ends_on)}
                    {end.estimated && ' (fin estimée : des heures restent à planifier)'}
                </dd>
            </dl>
            {end.align_to && canAlign && (
                <div className="flex flex-wrap items-center gap-x-4 border-t pt-2">
                    <p>
                        Toutes les heures sont planifiées et la session peut finir le {formatDay(end.align_to)}, avant la date saisie (
                        {formatDay(session.ends_on)}).
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={aligning}
                        onClick={() =>
                            router.post(
                                route('sessions.end.align', session.id),
                                {},
                                { preserveScroll: true, preserveState: true, onStart: () => setAligning(true), onFinish: () => setAligning(false) },
                            )
                        }
                    >
                        Aligner la fin
                    </Button>
                </div>
            )}
            {total === 0 ? (
                <p className="flex items-center gap-2 border-t pt-2">
                    <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" aria-hidden />
                    Aucune erreur de date repérée.
                </p>
            ) : (
                <div className="border-t pt-2">
                    <h3 className="flex items-center gap-2 font-semibold">
                        <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600" aria-hidden />
                        {total} point{total > 1 ? 's' : ''} à vérifier
                        {here > 0 && `, dont ${here} ${period.label === 'Ce mois' ? 'ce mois-ci' : 'cette semaine'}`}
                    </h3>
                    <ul className="divide-y">
                        {recap.points.map((p) => {
                            const all = open.includes(p.type) || p.items.length <= SHOWN + 1;

                            return (
                                <li key={p.type} className="grid sm:grid-cols-[14rem_1fr] sm:gap-2">
                                    <span className="pt-2 sm:flex sm:min-h-11 sm:items-center sm:self-start sm:pt-0">{p.title}</span>
                                    <span className="flex flex-wrap gap-x-4">
                                        {(all ? p.items : p.items.slice(0, SHOWN)).map((i) => (
                                            <span key={i.text}>{item(i)}</span>
                                        ))}
                                        {!all && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                className="text-muted-foreground min-h-11 px-2"
                                                onClick={() => setOpen((cur) => [...cur, p.type])}
                                            >
                                                + {p.items.length - SHOWN} autres
                                            </Button>
                                        )}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}
        </section>
    );
}
