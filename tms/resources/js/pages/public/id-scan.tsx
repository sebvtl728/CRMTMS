import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { readIdentityZone } from '@/lib/id-scan-ocr';
import { sendJson } from '@/lib/sessions';
import { Head } from '@inertiajs/react';
import { Camera, LoaderCircle } from 'lucide-react';
import { useRef, useState } from 'react';

interface Props {
    state: 'open' | 'invalid';
    organisme?: string;
    ocr_base?: string;
}

type Fields = { civility: string | null; first_name: string; last_name: string; birth_date: string };

/**
 * The phone page of an identity scan (QR code of « Ajouter une personne »,
 * no account): a photo of the document, read here; only the lines of its
 * bottom band are sent, the screen of the PC fills itself in.
 */
export default function PublicIdScan({ state, organisme, ocr_base }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [step, setStep] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [read, setRead] = useState<Fields | null>(null);
    const [detail, setDetail] = useState<string | null>(null);

    if (state === 'invalid' || !ocr_base) {
        return (
            <AuthLayout title="Lien invalide ou expiré" description="Ce lien ne fonctionne plus. Affichez un nouveau QR code sur l’ordinateur.">
                <Head title="Pièce d’identité" />
            </AuthLayout>
        );
    }

    const onPhoto = async (file: File | undefined) => {
        if (!file) return;
        setError(null);
        setDetail(null);
        const started = Date.now();
        let message = 'Lecture impossible : reprenez la photo, bande du bas bien nette et sans reflet.';
        let got = false;
        // true = stop trying (read, or a refusal other than « unreadable »).
        const tryLines = async (lines: string[]) => {
            setStep('Envoi à l’ordinateur…');
            const answer = await sendJson<{ fields: Fields }>('POST', window.location.pathname, { lines });
            if (answer.ok && answer.data) {
                got = true;
                setRead(answer.data.fields);
                return true;
            }
            if (answer.status === 404) message = 'Ce lien ne fonctionne plus. Affichez un nouveau QR code sur l’ordinateur.';
            else if (answer.status !== 422) message = answer.message ?? message;
            return answer.status !== 422;
        };
        try {
            const { seen } = await readIdentityZone(file, ocr_base, tryLines, setStep);
            if (!got) {
                setError(message);
                setDetail(describe(seen, Date.now() - started));
            }
        } catch {
            setError(got ? null : 'La lecture n’a pas pu se faire sur ce téléphone. Réessayez, ou saisissez l’identité sur l’ordinateur.');
        } finally {
            setStep(null);
            if (input.current) input.current.value = '';
        }
    };

    if (read) {
        return (
            <AuthLayout title="Pièce lue" description="L’identité s’affiche sur l’ordinateur : vérifiez-la là-bas avant d’enregistrer.">
                <Head title="Pièce d’identité" />
                <dl className="grid gap-1 text-base">
                    <div>
                        <dt className="text-muted-foreground inline">Nom : </dt>
                        <dd className="inline">{read.last_name}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground inline">Prénom : </dt>
                        <dd className="inline">{read.first_name}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground inline">Né(e) le : </dt>
                        <dd className="inline">{read.birth_date.split('-').reverse().join('/')}</dd>
                    </div>
                </dl>
                <p className="text-muted-foreground text-center text-sm">Vous pouvez fermer cette page.</p>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={`Pièce d’identité${organisme ? ` - ${organisme}` : ''}`} description="Carte d’identité, passeport ou titre de séjour">
            <Head title="Pièce d’identité" />
            <div className="grid gap-4">
                <p className="text-base">
                    Posez la pièce à plat, bien éclairée, et photographiez <strong>le côté avec la bande de caractères en bas</strong> (« &lt;&lt;&lt;
                    »). La photo reste sur ce téléphone.
                </p>
                <input
                    ref={input}
                    type="file"
                    accept="image/*"
                    capture="environment"
                    className="hidden"
                    onChange={(e) => onPhoto(e.target.files?.[0])}
                />
                <Button type="button" className="h-11 w-full" disabled={step !== null} onClick={() => input.current?.click()}>
                    {step !== null ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Camera className="h-4 w-4" />}
                    {step ?? 'Prendre la photo'}
                </Button>
                {error && <p className="text-destructive text-sm">{error}</p>}
                {detail && <p className="text-muted-foreground font-mono text-xs break-all">{detail}</p>}
            </div>
        </AuthLayout>
    );
}

/**
 * What the reading saw, for a failure reported to the support: each line's
 * length and its shape (letters « A », digits « 9 », fillers kept; the
 * document code kept, the identity hidden), and the time it took.
 */
function describe(seen: string[], ms: number): string {
    const lines = seen.map((l) => `${l.slice(0, 5)}${l.slice(5).replace(/[A-Z]/g, 'A').replace(/[0-9]/g, '9')} (${l.length})`);

    return `Détail : ${lines.length === 0 ? 'aucune ligne de bande lue' : lines.join(' / ')} · ${Math.round(ms / 1000)} s`;
}
