import { RegionStateBadge } from '@/components/marches/region-dossier-block';
import { RegionEntryFormDialog } from '@/components/marches/region-entry-form-dialog';
import { RegionExportDialog } from '@/components/marches/region-export-dialog';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/crm';
import { router } from '@inertiajs/react';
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

/** The trainees of a lot of a Région commitment, the state of their Région form and the import file of the lot. */
export function RegionLotTrainees({
    commitmentId,
    lotId,
    lotNumber,
    lines,
    canManage,
}: {
    commitmentId: string;
    lotId: string;
    lotNumber: string;
    lines: RegionLotLine[];
    canManage: boolean;
}) {
    const [opened, setOpened] = useState<RegionLotLine | null>(null);
    const [exporting, setExporting] = useState(false);
    const complete = lines.filter((l) => l.complete).length;

    const unmark = (line: RegionLotLine) =>
        router.delete(`/marches/${commitmentId}/region-forms/${line.enrolment_id}/exported`, { preserveScroll: true });

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-semibold">
                    Fiches Région · {complete} complète{complete > 1 ? 's' : ''} sur {lines.length}
                </p>
                {canManage && lines.length > 0 && (
                    <Button type="button" size="sm" variant="outline" onClick={() => setExporting(true)}>
                        Fichier d'import Région
                    </Button>
                )}
            </div>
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
                        {canManage && l.exported_at && (
                            <Button type="button" size="sm" variant="ghost" onClick={() => unmark(l)}>
                                Marquer comme non exporté
                            </Button>
                        )}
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
            {exporting && (
                <RegionExportDialog
                    commitmentId={commitmentId}
                    lotId={lotId}
                    title={`Lot ${lotNumber}`}
                    lines={lines}
                    open
                    onClose={() => setExporting(false)}
                    onOpenForm={(l) => {
                        setExporting(false);
                        setOpened(l);
                    }}
                />
            )}
        </div>
    );
}
