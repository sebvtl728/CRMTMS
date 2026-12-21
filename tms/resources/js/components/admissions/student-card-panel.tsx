import { CandidatureFiles } from '@/components/admissions/fields';
import InputError from '@/components/input-error';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { type CandidatureFileRow } from '@/types/admissions';
import { router } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { useState } from 'react';

/** « Carte d'étudiant des métiers »: the photo, the signature of the holder and the PDF, with what is still missing. */
export function StudentCardPanel({
    candidatureId,
    missing,
    files,
    canUpdate,
}: {
    candidatureId: string;
    missing: string[];
    files: CandidatureFileRow[];
    canUpdate: boolean;
}) {
    const [signing, setSigning] = useState(false);
    const [drawing, setDrawing] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);
    const signed = files.some((f) => f.kind === 'card_signature');

    const open = (value: boolean) => {
        setSigning(value);
        setDrawing('');
        setError(undefined);
    };

    const save = () =>
        router.post(
            `/admissions/candidatures/${candidatureId}/carte-etudiant/signature`,
            { drawing },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => open(false),
                onError: (errors) => setError(errors.drawing),
            },
        );

    return (
        <div className="grid gap-3 rounded-lg border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Label>Carte d'étudiant des métiers</Label>
                <Button asChild size="sm" variant="outline">
                    <a href={`/admissions/candidatures/${candidatureId}/carte-etudiant.pdf`} target="_blank" rel="noopener">
                        Carte d'étudiant (PDF)
                    </a>
                </Button>
            </div>
            <p className="text-muted-foreground text-xs">
                {missing.length === 0
                    ? 'La carte est complète.'
                    : `Il manque : ${missing.join(', ')}. La carte s'imprime quand même, avec des cases vides.`}
            </p>
            <div className="grid gap-1">
                <span className="text-xs font-semibold">Photo du titulaire (tête découverte)</span>
                <CandidatureFiles
                    candidatureId={candidatureId}
                    kind="card_photo"
                    files={files}
                    canUpdate={canUpdate}
                    label="Choisir la photo"
                    accept=".jpg,.jpeg,.png"
                    hint="JPG ou PNG, 5 Mo au plus. Une nouvelle photo remplace la précédente."
                />
            </div>
            <div className="grid gap-1">
                <span className="text-xs font-semibold">Signature du titulaire</span>
                <CandidatureFiles candidatureId={candidatureId} kind="card_signature" files={files} canUpdate={canUpdate} allowUpload={false} />
                {canUpdate && (
                    <div>
                        <Button type="button" size="sm" variant="outline" onClick={() => open(true)}>
                            <PenLine className="h-4 w-4" />
                            {signed ? 'Refaire la signature' : 'Faire signer sur place'}
                        </Button>
                    </div>
                )}
            </div>

            <Dialog open={signing} onOpenChange={open}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Signature du titulaire</DialogTitle>
                        <DialogDescription>Le titulaire signe dans le cadre. Sa signature est imprimée au recto de la carte.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1">
                        <SignaturePad onChange={setDrawing} invalid={error !== undefined} />
                        <InputError message={error} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" className="min-h-11" onClick={() => open(false)}>
                            Annuler
                        </Button>
                        <Button type="button" className="min-h-11" disabled={drawing === '' || busy} onClick={save}>
                            Enregistrer la signature
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
