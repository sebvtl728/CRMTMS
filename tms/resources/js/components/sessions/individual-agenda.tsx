import { AddSeances } from '@/components/sessions/individual-planning';
import { HATCHED, PlanningBoard, type PlanningPeriodData, type PlanningSeance } from '@/components/sessions/planning-board';
import { SeancePanel, type PanelAction } from '@/components/sessions/seance-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type ClosureRow } from '@/lib/sessions';
import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

/** As IndividualAgenda sends it. */
export interface AgendaProps {
    enrolment_id: string;
    period: PlanningPeriodData;
    holidays: Record<string, string>;
    closures: ClosureRow[];
    seances: PlanningSeance[];
    company_days: string[];
    placements: { from: string; to: string; label: string }[];
    hours: { planned: string; base: string; base_differs: boolean };
    can_edit: boolean;
    can_attendance: boolean;
    modules: { id: string; title: string; planned: string; exempted: boolean; adjustment_id: string | null }[];
}

/**
 * « Agenda » of a trainee's follow-up: his séances in a month or a week,
 * his state at each (exempted, catch-up, his hours, attendance), his days
 * in the company, and the changes of his planning from a séance's panel.
 */
export function IndividualAgenda({ agenda, name }: { agenda: AgendaProps; name: string }) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [dialog, setDialog] = useState<'modules' | 'catch_up' | null>(null);
    const selected = agenda.seances.find((s) => s.id === selectedId) ?? null;
    const base = `/enrolments/${agenda.enrolment_id}/planning`;

    const navigate = (view: 'month' | 'week', date: string) =>
        router.get(
            window.location.pathname,
            { onglet: 'agenda', view, date },
            { only: ['agenda'], preserveState: true, preserveScroll: true, replace: true },
        );

    const write = (method: 'post' | 'put' | 'delete', url: string, data: Record<string, unknown> = {}, done?: () => void) => {
        setBusy(true);
        setErrors({});
        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => done?.(),
            onError: (e: Record<string, string>) => setErrors(e),
            onFinish: () => setBusy(false),
        };
        if (method === 'delete') router.delete(url, { ...options, data: data as never });
        else router[method](url, data as never, options);
    };

    const act = (seance: PlanningSeance, action: PanelAction) => {
        const state = seance.individual!;
        switch (action.kind) {
            case 'exempt':
                return action.span === 'seance'
                    ? write('post', `${base}/exemptions`, { seance_ids: [seance.id], reason: action.reason || null })
                    : write('post', `${base}/exemptions`, { span: action.span, date: seance.date, reason: action.reason || null });
            case 'unexempt':
                return action.span === 'seance'
                    ? state.adjustment_id && write('delete', `${base}/adjustments/${state.adjustment_id}`)
                    : write('delete', `${base}/exemptions`, { span: action.span, date: seance.date });
            case 'hours':
                return write('put', `${base}/seances/${seance.id}/hours`, {
                    starts_at: action.start,
                    ends_at: action.end,
                    break_minutes: action.pause,
                });
            case 'clear_hours':
                return write('delete', `${base}/seances/${seance.id}/hours`);
            case 'remove_added':
                return state.adjustment_id && write('delete', `${base}/adjustments/${state.adjustment_id}`, {}, () => setSelectedId(null));
        }
    };

    const toolbar = agenda.can_edit ? (
        <>
            <Button variant="outline" size="sm" onClick={() => setDialog('modules')}>
                Dispenser d’un module
            </Button>
            <Button size="sm" onClick={() => setDialog('catch_up')}>
                <Plus className="h-4 w-4" />
                Ajouter un rattrapage
            </Button>
        </>
    ) : null;

    const legend = (
        <div className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
            <span className="flex items-center gap-1">
                <span className="bg-primary/10 border-l-primary inline-block h-3 w-4 rounded border-l-4" /> Séance de sa session
            </span>
            <span className="flex items-center gap-1">
                <span className="bg-muted border-l-muted-foreground/40 inline-block h-3 w-4 rounded border-l-4" /> Dispensé (barré)
            </span>
            <span className="flex items-center gap-1">
                <span className="border-primary inline-block h-3 w-4 rounded border border-dashed" /> Rattrapage
            </span>
            {agenda.company_days.length > 0 && (
                <span className="flex items-center gap-1">
                    <span className="inline-block h-3 w-4 rounded border" style={HATCHED} /> Entreprise
                </span>
            )}
            {agenda.can_attendance && (
                <span className="flex items-center gap-2">
                    <span className="bg-primary inline-block h-2 w-2 rounded-full" /> Présent
                    <span className="bg-muted-foreground inline-block h-2 w-2 rounded-full" /> Partiel
                    <span className="bg-destructive inline-block h-2 w-2 rounded-full" /> Absent
                </span>
            )}
            <span>Fond grisé : week-end, férié ou fermeture</span>
        </div>
    );

    return (
        <div className={`grid gap-4 ${selected ? 'lg:grid-cols-[minmax(0,1fr)_20rem]' : ''}`}>
            <div className="min-w-0">
                <PlanningBoard
                    period={agenda.period}
                    seances={agenda.seances}
                    holidays={agenda.holidays}
                    closures={agenda.closures}
                    showTrainer
                    companyDays={agenda.company_days}
                    placements={agenda.placements}
                    selectedId={selectedId}
                    toolbar={toolbar}
                    legend={legend}
                    onNavigate={navigate}
                    onOpen={(s) => {
                        setErrors({});
                        setSelectedId(s.id === selectedId ? null : s.id);
                    }}
                />
            </div>
            {selected && (
                <SeancePanel
                    key={selected.id}
                    seance={selected}
                    canEdit={agenda.can_edit}
                    busy={busy}
                    errors={errors}
                    onAct={(action) => act(selected, action)}
                    onClose={() => setSelectedId(null)}
                />
            )}

            <Dialog open={dialog === 'modules'} onOpenChange={(v) => !v && setDialog(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Dispenser {name} d’un module</DialogTitle>
                        <DialogDescription>
                            Toutes les séances du module, y compris celles créées plus tard. Ses heures prévues se recalculent ; le prix ne change
                            pas.
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="divide-y rounded-lg border">
                        {agenda.modules.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 p-2 text-sm">
                                <span>
                                    {m.title} <span className="text-muted-foreground">· {m.planned}</span>{' '}
                                    {m.exempted && <Badge variant="outline">Dispensé</Badge>}
                                </span>
                                {m.exempted && m.adjustment_id ? (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        disabled={busy}
                                        onClick={() => write('delete', `${base}/adjustments/${m.adjustment_id}`)}
                                    >
                                        Annuler la dispense
                                    </Button>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() => write('post', `${base}/exemptions`, { module_id: m.id })}
                                    >
                                        Dispenser du module
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                    {Object.values(errors)[0] && <p className="text-destructive text-sm">{Object.values(errors)[0]}</p>}
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'catch_up'} onOpenChange={(v) => !v && setDialog(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Ajouter un rattrapage à {name}</DialogTitle>
                        <DialogDescription>
                            Des séances d’une autre session : ses heures faites là comptent dans son dossier, jamais dans la session qui l’accueille.
                        </DialogDescription>
                    </DialogHeader>
                    <AddSeances
                        enrolmentId={agenda.enrolment_id}
                        busy={busy}
                        onAdd={(ids, reason) =>
                            write('post', `${base}/additions`, { seance_ids: ids, reason: reason || null }, () => setDialog(null))
                        }
                    />
                    {Object.values(errors)[0] && <p className="text-destructive text-sm">{Object.values(errors)[0]}</p>}
                </DialogContent>
            </Dialog>
        </div>
    );
}
