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

type Fields = Partial<Record<keyof typeof labels, string>>;

/** The fields found, in the order of the form. */
const labels = {
    civility: 'Civilité',
    last_name: 'Nom',
    first_name: 'Prénom',
    birth_date: 'Né(e) le',
    mobile: 'Portable',
    email: 'E-mail',
    address_line1: 'Adresse',
    address_line2: 'Complément',
    postal_code: 'Code postal',
    city: 'Ville',
    france_travail_id: 'N° France Travail',
};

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
                <Head title="Scan d’un document" />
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
            setStep('Lecture du document…');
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
            <AuthLayout title="Document lu" description="Les champs trouvés s’affichent sur l’ordinateur : vérifiez-les là-bas avant d’enregistrer.">
                <Head title="Scan d’un document" />
                <dl className="grid gap-1 text-base">
                    {Object.entries(labels)
                        .filter(([key]) => read[key as keyof Fields])
                        .map(([key, label]) => (
                            <div key={key}>
                                <dt className="text-muted-foreground inline">{label} : </dt>
                                <dd className="inline">
                                    {key === 'birth_date' ? read.birth_date?.split('-').reverse().join('/') : read[key as keyof Fields]}
                                </dd>
                            </div>
                        ))}
                </dl>
                <p className="text-muted-foreground text-center text-sm">Vous pouvez fermer cette page.</p>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={`Scan d’un document${organisme ? ` - ${organisme}` : ''}`} description="Pièce d’identité, attestation, CV, courrier…">
            <Head title="Scan d’un document" />
            <div className="grid gap-4">
                <p className="text-base">
                    Posez le document à plat, bien éclairé. Pour une pièce d’identité, photographiez{' '}
                    <strong>le côté avec la bande de caractères</strong> (« &lt;&lt;&lt; », au dos de la nouvelle carte). La photo est lue par
                    l’organisme puis effacée, jamais gardée ; seul le texte lu peut être transmis à son assistant IA.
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
        // Halved step by step, smoothed: Safari's one-step reduction breaks fine print into jagged pixels the server cannot read.
        let source: CanvasImageSource = bitmap;
        let width = bitmap.width;
        let height = bitmap.height;
        const target = { width: Math.round(bitmap.width * scale), height: Math.round(bitmap.height * scale) };
        let canvas = document.createElement('canvas');
        do {
            width = Math.max(target.width, Math.round(width / 2));
            height = Math.max(target.height, Math.round(height / 2));
            const step = document.createElement('canvas');
            step.width = width;
            step.height = height;
            const context = step.getContext('2d');
            if (!context) return file;
            context.imageSmoothingEnabled = true;
            context.imageSmoothingQuality = 'high';
            context.drawImage(source, 0, 0, width, height);
            source = step;
            canvas = step;
        } while (width > target.width || height > target.height);
        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));

        return blob ?? file;
    } catch {
        return file;
    }
}
