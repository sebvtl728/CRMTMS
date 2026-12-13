import { Button } from '@/components/ui/button';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Choice {
    lot_id: string;
    commitment_id: string;
    buyer_organisation_id: string;
    label: string;
}

interface FundingRow {
    id: string;
    label: string;
    lot: { id: string; commitment_id: string; label: string } | null;
}

/**
 * « Marché / lot » in the Informations card of a dossier: the lot its fundings
 * by a public buyer are linked to; choosing one links them all.
 */
export function DossierCommitmentField({
    dossier_id,
    fundings,
    current_lot_id,
    proposed_lot_id,
    choices,
    can_manage,
}: {
    dossier_id: string;
    fundings: FundingRow[];
    current_lot_id: string | null;
    proposed_lot_id: string | null;
    choices: Choice[];
    can_manage: boolean;
}) {
    const [value, setValue] = useState(current_lot_id ?? proposed_lot_id ?? '');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const current = fundings.find((f) => f.lot && f.lot.id === current_lot_id)?.lot ?? null;
    const mixed = current_lot_id === null && fundings.some((f) => f.lot !== null);

    const save = (lotId: string) => {
        setBusy(true);
        router.put(
            `/marches/dossiers/${dossier_id}/lot`,
            { lot_id: lotId || null },
            {
                preserveScroll: true,
                onError: (e) => setError(e.lot_id ?? Object.values(e)[0] ?? null),
                onSuccess: () => setError(null),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <div className="grid gap-1 text-sm">
            {current && (
                <Link href={`/marches/${current.commitment_id}`} className="text-primary hover:underline">
                    {current.label}
                </Link>
            )}
            {mixed && (
                <ul className="grid gap-0.5">
                    {fundings.map((f) => (
                        <li key={f.id}>
                            {f.label} : {f.lot ? f.lot.label : 'aucun lot'}
                        </li>
                    ))}
                </ul>
            )}
            {!current && !mixed && !can_manage && <span>Aucun lot</span>}
            {can_manage && choices.length > 0 && (
                <div className="flex flex-wrap items-center gap-2">
                    <select
                        aria-label="Lot du marché"
                        className="border-input bg-background rounded-md border px-2 py-1 text-sm"
                        value={value}
                        onChange={(e) => setValue(e.target.value)}
                    >
                        <option value="">Aucun lot</option>
                        {choices.map((c) => (
                            <option key={c.lot_id} value={c.lot_id}>
                                {c.label}
                                {c.lot_id === proposed_lot_id && current_lot_id === null ? ' (proposé)' : ''}
                            </option>
                        ))}
                    </select>
                    {value !== (current_lot_id ?? '') && (
                        <Button size="sm" variant="outline" onClick={() => save(value)} disabled={busy}>
                            {value === '' ? 'Détacher' : 'Rattacher'}
                        </Button>
                    )}
                </div>
            )}
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
