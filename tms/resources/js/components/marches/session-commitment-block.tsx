import { type QuantityLabels } from '@/components/marches/orders';
import { PlacesBadge, type PlaceCounts } from '@/components/marches/places-badge';
import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';

interface Linked {
    lot_id: string;
    commitment_id: string;
    commitment_title: string;
    label: string | null;
    counts: PlaceCounts;
    unfunded: number;
    can_open: boolean;
    can_detach: boolean;
    order: { number: string; ordered: QuantityLabels; consumed: QuantityLabels } | null;
}

interface Choice {
    lot_id: string;
    commitment_id: string;
    label: string;
}

/** « Marché public » on a session: its lot and places, or the lots it may be filed under. */
export function SessionCommitmentBlock({
    session_id,
    linked,
    choices,
    can_manage,
}: {
    session_id: string;
    linked: Linked | null;
    choices: Choice[];
    can_manage: boolean;
}) {
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const options = { preserveScroll: true, onError: (e: Record<string, string>) => setError(Object.values(e)[0] ?? null) };

    if (linked) {
        return (
            <div className="grid gap-1 text-sm">
                <div className="flex flex-wrap items-center gap-3">
                    {linked.can_open ? (
                        <Link href={`/marches/${linked.commitment_id}`} className="text-primary hover:underline">
                            {linked.label}
                        </Link>
                    ) : (
                        <span>{linked.commitment_title}</span>
                    )}
                    <PlacesBadge counts={linked.counts} />
                    {linked.can_detach && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => router.delete(`/marches/${linked.commitment_id}/sessions/${session_id}`, options)}
                        >
                            Détacher
                        </Button>
                    )}
                </div>
                {linked.order && (
                    <p>
                        Bon de commande {linked.order.number} : {linked.order.consumed.places ?? '—'} / {linked.order.ordered.places ?? '—'} places ·{' '}
                        {linked.order.consumed.hours ?? '—'} / {linked.order.ordered.hours ?? '—'} · {linked.order.consumed.amount ?? '—'} /{' '}
                        {linked.order.ordered.amount ?? '—'}
                    </p>
                )}
                {linked.unfunded > 0 && (
                    <p className="text-destructive inline-flex items-center gap-1">
                        <AlertTriangle className="h-4 w-4" />
                        {linked.unfunded} stagiaire{linked.unfunded > 1 ? 's' : ''} sans financement du marché
                    </p>
                )}
                {error && <p className="text-destructive">{error}</p>}
            </div>
        );
    }

    const choice = choices.find((c) => c.lot_id === value);
    return can_manage ? (
        <div className="grid gap-1 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <select
                    aria-label="Lot du marché"
                    className="border-input bg-background rounded-md border px-2 py-1 text-sm"
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                >
                    <option value="">Choisir un lot</option>
                    {choices.map((c) => (
                        <option key={c.lot_id} value={c.lot_id}>
                            {c.label}
                        </option>
                    ))}
                </select>
                {choice && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`/marches/${choice.commitment_id}/lots/${choice.lot_id}/sessions`, { session_id }, options)}
                    >
                        Rattacher
                    </Button>
                )}
            </div>
            {error && <p className="text-destructive">{error}</p>}
        </div>
    ) : null;
}
