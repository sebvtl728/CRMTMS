import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { type Option } from '@/lib/crm';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect } from 'react';

/**
 * « Annuler le devis »: a reason of the organisme's list (required) and a
 * comment. Also the one requalification of a quote refused before « Annulé »
 * existed ($requalify).
 */
export function QuoteCancelDialog({
    quoteId,
    number,
    reasons,
    requalify,
    open,
    onClose,
}: {
    quoteId: string;
    number: string;
    reasons: Option[];
    requalify: boolean;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ cancel_reason_id: '', cancel_comment: '' });

    useEffect(() => {
        if (open) {
            reset();
            clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('crm.quotes.cancel', quoteId), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{requalify ? `Requalifier le devis ${number} en annulé` : `Annuler le devis ${number}`}</DialogTitle>
                        <DialogDescription>
                            {requalify
                                ? 'Le devis passe de « Refusé » à « Annulé » et ne compte plus dans les statistiques de devis. Cette modification est possible une seule fois.'
                                : "Le devis ne compte plus dans les statistiques de devis. L'annulation est définitive."}{' '}
                            L'opportunité ne change pas d'étape.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="quote-cancel-reason">Motif d'annulation *</Label>
                        <Select value={data.cancel_reason_id} onValueChange={(v) => setData('cancel_reason_id', v)}>
                            <SelectTrigger id="quote-cancel-reason" aria-invalid={Boolean(errors.cancel_reason_id)}>
                                <SelectValue placeholder="Choisissez un motif" />
                            </SelectTrigger>
                            <SelectContent>
                                {reasons.map((r) => (
                                    <SelectItem key={r.value} value={r.value}>
                                        {r.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.cancel_reason_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="quote-cancel-comment">Commentaire (facultatif)</Label>
                        <textarea
                            id="quote-cancel-comment"
                            rows={3}
                            maxLength={2000}
                            value={data.cancel_comment}
                            onChange={(e) => setData('cancel_comment', e.target.value)}
                            className="border-input bg-background focus:ring-ring w-full rounded-md border px-3 py-2 text-sm focus:ring-2 focus:outline-hidden"
                        />
                        <InputError message={errors.cancel_comment} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Fermer
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            {requalify ? 'Requalifier en annulé' : 'Annuler le devis'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
