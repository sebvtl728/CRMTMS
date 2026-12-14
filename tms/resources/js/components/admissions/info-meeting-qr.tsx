import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { sendJson } from '@/lib/sessions';
import { router } from '@inertiajs/react';
import { QrCode } from 'lucide-react';
import { useState } from 'react';

/**
 * The public link of the meeting (the day before and the day of the meeting): opens it,
 * shows the QR code full screen, closes or reopens it.
 */
export function InfoMeetingQrPanel({
    meetingId,
    link,
    canOpen,
    canUpdate,
}: {
    meetingId: string;
    link: { url: string; svg: string } | null;
    canOpen: boolean;
    canUpdate: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const base = `/admissions/infos-collectives/${meetingId}/link`;

    const show = async () => {
        setError(null);
        if (link === null) {
            setBusy(true);
            const answer = await sendJson<{ url: string }>('POST', base);
            setBusy(false);
            if (!answer.ok) {
                setError(answer.message);
                return;
            }
            router.reload({ only: ['link'] });
        }
        setOpen(true);
    };
    const close = async () => {
        if (
            !window.confirm(
                'Fermer le lien ? Les participants ne pourront plus envoyer leur fiche (vous pourrez le rouvrir jusqu’au jour de l’info collective).',
            )
        )
            return;
        await sendJson('DELETE', base);
        setOpen(false);
        router.reload({ only: ['link'] });
    };

    if (!canUpdate) return null;
    if (!canOpen) {
        return <p className="text-muted-foreground text-sm">Le QR code s’affiche à partir de la veille de l’info collective.</p>;
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Button onClick={show} disabled={busy}>
                <QrCode className="h-4 w-4" />
                {link ? 'Afficher le QR code' : 'Ouvrir le lien et afficher le QR code'}
            </Button>
            {link && (
                <Button variant="outline" onClick={close}>
                    Fermer le lien
                </Button>
            )}
            {link && <span className="text-muted-foreground text-sm">Lien ouvert.</span>}
            {error && <p className="text-destructive text-sm">{error}</p>}
            <Dialog open={open && link !== null} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Scannez pour remplir votre fiche</DialogTitle>
                        <DialogDescription>Ou ouvrez l’adresse ci-dessous sur votre téléphone.</DialogDescription>
                    </DialogHeader>
                    {link && (
                        <div className="grid justify-items-center gap-4">
                            <div className="w-full max-w-sm [&>svg]:h-auto [&>svg]:w-full" dangerouslySetInnerHTML={{ __html: link.svg }} />
                            <p className="text-center text-sm break-all">{link.url}</p>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
