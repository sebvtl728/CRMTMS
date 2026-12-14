import type { RegionLotLine } from '@/components/marches/region-lot-trainees';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

/**
 * « Fichier d'import Région » of a lot or of the whole commitment (Marchés
 * M6b): how many trainees are complete, what the others lack, and the file of
 * the complete ones (by default those never exported). Downloading marks them
 * exported, so the page is reloaded afterwards.
 */
export function RegionExportDialog({
    commitmentId,
    lotId,
    title,
    lines,
    open,
    onClose,
    onOpenForm,
}: {
    commitmentId: string;
    lotId: string | null;
    title: string;
    lines: RegionLotLine[];
    open: boolean;
    onClose: () => void;
    onOpenForm: (line: RegionLotLine) => void;
}) {
    const [onlyNew, setOnlyNew] = useState(true);
    const complete = lines.filter((l) => l.complete);
    const incomplete = lines.filter((l) => !l.complete);
    const toWrite = complete.filter((l) => !onlyNew || l.exported_at === null);
    const params = new URLSearchParams({ new: onlyNew ? '1' : '0', ...(lotId ? { lot: lotId } : {}) });

    const download = () => {
        window.location.href = `/marches/${commitmentId}/import-region.csv?${params.toString()}`;
        setTimeout(() => router.reload({ only: ['lots'] }), 1500);
        onClose();
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Fichier d'import Région</DialogTitle>
                    <DialogDescription>
                        {title} : {complete.length} stagiaire{complete.length > 1 ? 's' : ''} complet{complete.length > 1 ? 's' : ''},{' '}
                        {incomplete.length} incomplet{incomplete.length > 1 ? 's' : ''}. Seules les fiches complètes partent dans le fichier.
                    </DialogDescription>
                </DialogHeader>

                <div className="flex items-center gap-2">
                    <Checkbox id="region-only-new" checked={onlyNew} onCheckedChange={(c) => setOnlyNew(c === true)} />
                    <Label htmlFor="region-only-new">Seulement ceux jamais exportés</Label>
                </div>
                <p className="text-sm">
                    {toWrite.length === 0
                        ? 'Aucun stagiaire complet à exporter.'
                        : `${toWrite.length} ligne${toWrite.length > 1 ? 's' : ''} dans le fichier.`}
                </p>

                {incomplete.length > 0 && (
                    <div className="grid gap-2">
                        <p className="text-sm font-semibold">À compléter</p>
                        {incomplete.map((l) => (
                            <div key={l.enrolment_id} className="flex flex-wrap items-start justify-between gap-2 text-sm">
                                <span>
                                    <span className="font-medium">{l.name}</span>
                                    <span className="text-muted-foreground block">{l.messages.join(' · ')}</span>
                                </span>
                                <Button type="button" size="sm" variant="outline" onClick={() => onOpenForm(l)}>
                                    Fiche
                                </Button>
                            </div>
                        ))}
                    </div>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Fermer
                    </Button>
                    <Button type="button" onClick={download} disabled={toWrite.length === 0}>
                        <Download className="size-4" /> Télécharger
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
