import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface PendingRow {
    id: string;
    trainer: string;
    /** « Du 29/03/2027 09:00 au 29/03/2027 17:30 » (Paris time). */
    label: string;
    reason: string | null;
    requested_at: string | null;
}

interface Props {
    unavailabilities: PendingRow[];
    status?: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Indisponibilités à valider', href: '/indisponibilites' }];

/**
 * « Indisponibilités à valider »: the unavailabilities trainers entered in
 * « Mon planning », within the validator's scope; approve, or refuse with an
 * optional reason shown to the trainer.
 */
export default function Unavailabilities({ unavailabilities }: Props) {
    const [refusing, setRefusing] = useState<PendingRow | null>(null);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ reason: '' });

    const approve = (row: PendingRow) => router.post(route('unavailabilities.approve', row.id), {}, { preserveScroll: true });

    const close = () => {
        setRefusing(null);
        reset();
        clearErrors();
    };

    const refuse: FormEventHandler = (e) => {
        e.preventDefault();
        if (refusing) {
            post(route('unavailabilities.refuse', refusing.id), { preserveScroll: true, onSuccess: close });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Indisponibilités à valider" />

            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Indisponibilités à valider"
                    description="Indisponibilités saisies par les formateurs dans « Mon planning ». Seules les indisponibilités validées comptent dans les alertes du planning des séances."
                />

                {unavailabilities.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucune indisponibilité en attente.</p>
                ) : (
                    <ul className="divide-y rounded-md border text-sm">
                        {unavailabilities.map((row) => (
                            <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
                                <div className="flex flex-col">
                                    <span className="font-medium">{row.trainer}</span>
                                    <span>
                                        {row.label}
                                        {row.reason && <span className="text-muted-foreground"> · {row.reason}</span>}
                                    </span>
                                    {row.requested_at && <span className="text-muted-foreground text-xs">Saisie le {row.requested_at}</span>}
                                </div>
                                <div className="flex gap-2">
                                    <Button size="sm" onClick={() => approve(row)}>
                                        Valider
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => setRefusing(row)}>
                                        Refuser
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <Dialog open={refusing !== null} onOpenChange={(o) => !o && close()}>
                <DialogContent>
                    <form onSubmit={refuse} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>Refuser l'indisponibilité</DialogTitle>
                            <DialogDescription>
                                {refusing?.trainer} · {refusing?.label}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="refusal_reason">Motif (facultatif, visible du formateur)</Label>
                            <Input id="refusal_reason" maxLength={200} value={data.reason} onChange={(e) => setData('reason', e.target.value)} />
                            <InputError message={errors.reason} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={close}>
                                Annuler
                            </Button>
                            <Button type="submit" variant="destructive" disabled={processing}>
                                Refuser
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
