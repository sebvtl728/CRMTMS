import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { sendJson } from '@/lib/sessions';
import { Head } from '@inertiajs/react';
import { Camera, LoaderCircle } from 'lucide-react';
import { useRef, useState } from 'react';

interface Props {
    state: 'open' | 'invalid';
    organisme?: string;
}

type Fields = { civility: string | null; first_name: string; last_name: string; birth_date: string };

/**
 * The phone page of an identity scan (QR code of « Ajouter une personne »,
 * no account): a photo of the document, made smaller here, read by Octopus
 * (never kept); the screen of the PC fills itself in.
 */
export default function PublicIdScan({ state, organisme }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [step, setStep] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [read, setRead] = useState<Fields | null>(null);
    const [detail, setDetail] = useState<string | null>(null);

    if (state === 'invalid') {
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
        try {
            setStep('Envoi de la photo…');
            const body = new FormData();
            body.append('photo', await smaller(file), 'piece.jpg');
            setStep('Lecture de la pièce…');
            const answer = await sendJson<{ fields: Fields }>('POST', window.location.pathname, body);
            if (answer.ok && answer.data) {
                setRead(answer.data.fields);
            } else if (answer.status === 404) {
                setError('Ce lien ne fonctionne plus. Affichez un nouveau QR code sur l’ordinateur.');
            } else {
                setError(answer.message);
                if (answer.status === 422 && answer.errors.detail !== undefined) {
                    setDetail(`Détail : ${answer.errors.detail || 'aucune ligne de bande lue'} · ${Math.round((Date.now() - started) / 1000)} s`);
                }
            }
        } catch {
            setError('La photo n’a pas pu être envoyée. Vérifiez la connexion et réessayez.');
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
                    »). La photo est lue par l’organisme puis effacée, jamais gardée.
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
 * The photo at most 2000 px on its long side, turned upright, in JPEG (a few
 * hundred kilobytes, not the phone's megabytes); as taken if it cannot be.
 */
async function smaller(file: File): Promise<Blob> {
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d')?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));

        return blob ?? file;
    } catch {
        return file;
    }
}
