import { RegionStateBadge } from '@/components/marches/region-dossier-block';
import { RegionEntryFormDialog } from '@/components/marches/region-entry-form-dialog';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/crm';
import { useState } from 'react';

export interface RegionLotLine {
    enrolment_id: string;
    dossier_id: string;
    name: string;
    complete: boolean;
    missing: number;
    messages: string[];
    exported_at: string | null;
}

/** The trainees of a lot of a Région commitment and the state of their Région form. */
export function RegionLotTrainees({ lines }: { lines: RegionLotLine[] }) {
    const [opened, setOpened] = useState<RegionLotLine | null>(null);
    const complete = lines.filter((l) => l.complete).length;

    return (
        <div className="grid gap-2">
            <p className="text-sm font-semibold">
                Fiches Région · {complete} complète{complete > 1 ? 's' : ''} sur {lines.length}
            </p>
            {lines.length === 0 && <p className="text-muted-foreground text-sm">Aucun stagiaire financé par ce lot.</p>}
            {lines.map((l) => (
                <div key={l.enrolment_id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span>
                        <span className="font-medium">{l.name}</span>
                        {l.exported_at && <span className="text-muted-foreground"> · exporté le {formatDate(l.exported_at)}</span>}
                        {!l.complete && l.messages.length > 0 && (
                            <span className="text-muted-foreground block">
                                {l.messages.slice(0, 2).join(' · ')}
                                {l.messages.length > 2 ? ' …' : ''}
                            </span>
                        )}
                    </span>
                    <span className="flex items-center gap-2">
                        <RegionStateBadge complete={l.complete} missing={l.missing} />
                        <Button type="button" size="sm" variant="outline" onClick={() => setOpened(l)}>
                            Fiche
                        </Button>
                    </span>
                </div>
            ))}
            {opened && (
                <RegionEntryFormDialog
                    dossierId={opened.dossier_id}
                    enrolmentId={opened.enrolment_id}
                    name={opened.name}
                    open
                    onClose={() => setOpened(null)}
                />
            )}
        </div>
    );
}
