import InputError from '@/components/input-error';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { LoaderCircle, PenLine } from 'lucide-react';

/**
 * The « Signer » block of a public booklet page: a drawing, a 6-digit code
 * received by e-mail, then the signature. The page keeps the state and the
 * calls; this block only shows them.
 */
export function CodeSignature({
    codeSent,
    code,
    drawing,
    busy,
    errors,
    signLabel,
    onCode,
    onDrawing,
    onAskCode,
    onSign,
}: {
    codeSent: boolean;
    code: string;
    drawing: string;
    busy: boolean;
    errors: Record<string, string | undefined>;
    signLabel: string;
    onCode: (code: string) => void;
    onDrawing: (drawing: string) => void;
    onAskCode: () => void;
    onSign: () => void;
}) {
    return (
        <section className="flex flex-col gap-4 rounded-md border p-4">
            <h2 className="font-semibold">Signer</h2>
            <SignaturePad id="drawing" onChange={onDrawing} invalid={!!errors.drawing} />
            <InputError message={errors.drawing} />
            <div className="grid gap-1">
                <Button variant="outline" className="justify-self-start" disabled={busy} onClick={onAskCode}>
                    {codeSent ? 'Recevoir un nouveau code' : 'Recevoir mon code'}
                </Button>
                {codeSent && <p className="text-muted-foreground text-xs">Un code à 6 chiffres vous a été envoyé par e-mail (valable 10 minutes).</p>}
            </div>
            <div className="grid max-w-48 gap-1">
                <Label htmlFor="code">Code reçu par e-mail</Label>
                <Input
                    id="code"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    value={code}
                    onChange={(e) => onCode(e.target.value)}
                />
                <InputError message={errors.code} />
            </div>
            <InputError message={errors.general} />
            <Button className="justify-self-start" disabled={busy || drawing === '' || code.trim().length !== 6} onClick={onSign}>
                {busy ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <PenLine className="h-4 w-4" />}
                {signLabel}
            </Button>
        </section>
    );
}
