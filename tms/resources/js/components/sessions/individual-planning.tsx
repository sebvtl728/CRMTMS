import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDay } from '@/lib/crm';
import { sendJson } from '@/lib/sessions';
import { useEffect, useState } from 'react';

interface Available {
    sessions: { id: string; label: string }[];
    seances: { id: string; date: string; start: string; end: string; module: string | null; conflict: boolean }[];
}

/** « Ajouter des séances » of another session (catch-up, personalised path). */
export function AddSeances({ enrolmentId, busy, onAdd }: { enrolmentId: string; busy: boolean; onAdd: (ids: string[], reason: string) => void }) {
    const [q, setQ] = useState('');
    const [session, setSession] = useState('');
    const [found, setFound] = useState<Available>({ sessions: [], seances: [] });
    const [picked, setPicked] = useState<string[]>([]);
    const [reason, setReason] = useState('');

    useEffect(() => {
        const timer = window.setTimeout(async () => {
            const params = new URLSearchParams({ q, ...(session ? { session } : {}) });
            const answer = await sendJson<Available>('GET', `/enrolments/${enrolmentId}/planning/available?${params.toString()}`);
            if (answer.ok && answer.data) setFound(answer.data);
        }, 250);
        return () => window.clearTimeout(timer);
    }, [enrolmentId, q, session]);

    return (
        <section className="grid gap-2 rounded-lg border p-3">
            <h3 className="text-sm font-medium">Ajouter des séances d'une autre session</h3>
            <div className="grid gap-2 sm:grid-cols-2">
                <div className="grid gap-1">
                    <Label htmlFor="add_search">Rechercher une session</Label>
                    <Input id="add_search" value={q} placeholder="Numéro ou intitulé" onChange={(e) => setQ(e.target.value)} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="add_session">Session</Label>
                    <select
                        id="add_session"
                        className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                        value={session}
                        onChange={(e) => {
                            setSession(e.target.value);
                            setPicked([]);
                        }}
                    >
                        <option value="">Choisir…</option>
                        {found.sessions.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                </div>
            </div>
            {session && found.seances.length === 0 && <p className="text-muted-foreground text-sm">Aucune séance disponible pour lui.</p>}
            {found.seances.length > 0 && (
                <ul className="max-h-64 divide-y overflow-y-auto rounded-lg border">
                    {found.seances.map((s) => (
                        <li key={s.id} className="flex items-center gap-2 p-2 text-sm">
                            <input
                                type="checkbox"
                                aria-label={`Ajouter la séance du ${formatDay(s.date)}`}
                                checked={picked.includes(s.id)}
                                onChange={() => setPicked((c) => (c.includes(s.id) ? c.filter((x) => x !== s.id) : [...c, s.id]))}
                            />
                            <span>
                                {formatDay(s.date)} · {s.start}–{s.end}
                                {s.module && <span className="text-muted-foreground"> · {s.module}</span>}{' '}
                                {s.conflict && <Badge variant="destructive">Chevauche une de ses séances</Badge>}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {picked.length > 0 && (
                <div className="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                    <div className="grid gap-1">
                        <Label htmlFor="add_reason">Motif (facultatif)</Label>
                        <Input id="add_reason" value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} />
                    </div>
                    <Button
                        disabled={busy}
                        onClick={() => {
                            onAdd(picked, reason);
                            setPicked([]);
                            setReason('');
                        }}
                    >
                        Ajouter {picked.length > 1 ? `${picked.length} séances` : 'la séance'}
                    </Button>
                </div>
            )}
        </section>
    );
}
