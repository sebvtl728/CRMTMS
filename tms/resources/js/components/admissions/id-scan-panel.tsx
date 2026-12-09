import { Button } from '@/components/ui/button';
import { sendJson } from '@/lib/sessions';
import { ScanLine } from 'lucide-react';
import { useEffect, useState } from 'react';

/** The fields found on the document (only those found). */
export type ScannedIdentity = Partial<
    Record<
        | 'civility'
        | 'first_name'
        | 'last_name'
        | 'birth_date'
        | 'mobile'
        | 'email'
        | 'address_line1'
        | 'address_line2'
        | 'postal_code'
        | 'city'
        | 'france_travail_id',
        string
    >
>;

/**
 * « Scanner un document » in « Ajouter une personne »: a QR code for a
 * phone (link of 10 minutes), then the screen asks every second and hands
 * the fields found on the document to `onRead`.
 */
export function IdScanPanel({ meetingId, onRead }: { meetingId: string; onRead: (identity: ScannedIdentity) => void }) {
    const [scan, setScan] = useState<{ token: string; url: string; svg: string } | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const base = `/admissions/infos-collectives/${meetingId}/id-scan`;

    const start = async () => {
        setBusy(true);
        setMessage(null);
        const answer = await sendJson<{ token: string; url: string; svg: string }>('POST', base);
        setBusy(false);
        if (!answer.ok || !answer.data) {
            setMessage(answer.message);
            return;
        }
        setScan(answer.data);
    };

    useEffect(() => {
        if (scan === null) return;
        // One request at a time; nothing is applied once cancelled or closed.
        let live = true;
        let timer = 0;
        const ask = async () => {
            const answer = await sendJson<{ status: 'waiting' } | { status: 'read'; fields: ScannedIdentity }>('GET', `${base}/${scan.token}`);
            if (!live) return;
            if (!answer.ok) {
                live = false;
                setScan(null);
                setMessage(answer.status === 404 ? 'Le QR code a expiré : affichez-en un nouveau.' : answer.message);
                return;
            }
            if (answer.data?.status === 'read') {
                live = false;
                setScan(null);
                setMessage('Fiche remplie depuis le document : vérifiez chaque champ et complétez le reste.');
                onRead(answer.data.fields);
                return;
            }
            timer = window.setTimeout(ask, 1000);
        };
        timer = window.setTimeout(ask, 1000);

        return () => {
            window.clearTimeout(timer);
            // Cancelled or dialog closed before the read: the server forgets it now.
            if (live) void sendJson('DELETE', `${base}/${scan.token}`);
            live = false;
        };
    }, [scan, base, onRead]);

    if (scan === null) {
        return (
            <div className="grid gap-1">
                <Button type="button" variant="outline" onClick={start} disabled={busy} className="justify-self-start">
                    <ScanLine className="h-4 w-4" />
                    Scanner un document
                </Button>
                {message && <p className="text-muted-foreground text-sm">{message}</p>}
            </div>
        );
    }

    return (
        <div className="grid justify-items-center gap-2 rounded-lg border p-4">
            <p className="text-center text-sm">
                Scannez avec un téléphone, puis photographiez une pièce d’identité (côté bande MRZ) ou tout document portant l’identité. Les champs se
                rempliront ici.
            </p>
            <div className="w-48 [&>svg]:h-auto [&>svg]:w-full" dangerouslySetInnerHTML={{ __html: scan.svg }} />
            <p className="text-muted-foreground text-center text-xs break-all">{scan.url}</p>
            <Button type="button" variant="ghost" size="sm" onClick={() => setScan(null)}>
                Annuler le scan
            </Button>
        </div>
    );
}
