import { Badge } from '@/components/ui/badge';

export interface PlaceCounts {
    bought: number | null;
    entered: number;
    abandoned: number;
    waitlisted: number;
    remaining: number | null;
}

/** Places of a lot or a commitment: « 7 / 10 », an overrun in the alert colour. */
export function PlacesBadge({ counts }: { counts: PlaceCounts }) {
    if (counts.remaining !== null && counts.remaining < 0) {
        const over = -counts.remaining;
        return (
            <Badge variant="destructive">
                Dépassement de {over} place{over > 1 ? 's' : ''}
            </Badge>
        );
    }

    return (
        <span className="text-sm tabular-nums">
            {counts.entered} / {counts.bought ?? '-'}
            {counts.remaining !== null && (
                <span className="text-muted-foreground">
                    {' '}
                    ({counts.remaining} restante{counts.remaining > 1 ? 's' : ''})
                </span>
            )}
        </span>
    );
}

/** The detail of the counts: entered, abandons inside, waitlisted apart. */
export function PlacesDetail({ counts }: { counts: PlaceCounts }) {
    return (
        <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-5">
            <div>
                <dt className="text-muted-foreground">Achetées</dt>
                <dd className="tabular-nums">{counts.bought ?? 'Sans plafond'}</dd>
            </div>
            <div>
                <dt className="text-muted-foreground">Entrées</dt>
                <dd className="tabular-nums">{counts.entered}</dd>
            </div>
            <div>
                <dt className="text-muted-foreground">dont abandons</dt>
                <dd className="tabular-nums">{counts.abandoned}</dd>
            </div>
            <div>
                <dt className="text-muted-foreground">En attente</dt>
                <dd className="tabular-nums">{counts.waitlisted}</dd>
            </div>
            <div>
                <dt className="text-muted-foreground">Restantes</dt>
                <dd>{counts.remaining === null ? '-' : <PlacesBadge counts={counts} />}</dd>
            </div>
        </dl>
    );
}
