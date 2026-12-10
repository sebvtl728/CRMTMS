import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface PendingTrainer {
    id: string;
    label: string;
    email: string | null;
    status_label: string;
    das: string[];
    created_by: string | null;
    created_at: string | null;
}

interface Props {
    trainers: PendingTrainer[];
    status?: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Formateurs à valider', href: '/admin/trainer-approvals' }];

function RefuseDialog({ trainer, onClose }: { trainer: PendingTrainer; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.trainer-approvals.refuse', trainer.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Refuser {trainer.label}</DialogTitle>
                        <DialogDescription>
                            Le formateur reste dans la liste des formateurs avec l'état « Refusé » et ne pourra pas être affecté à une séance. Le
                            motif est visible sur sa fiche.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="refuse_reason">Motif du refus *</Label>
                        <textarea
                            id="refuse_reason"
                            className="border-input bg-background min-h-20 rounded-md border p-2 text-sm"
                            maxLength={500}
                            value={data.reason}
                            onChange={(e) => setData('reason', e.target.value)}
                        />
                        <InputError message={errors.reason} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" variant="destructive" disabled={processing}>
                            Refuser
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function TrainerApprovals({ trainers }: Props) {
    const [refusing, setRefusing] = useState<PendingTrainer | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Formateurs à valider" />

            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Formateurs à valider"
                    description="Les formateurs indépendants ajoutés par quelqu'un qui n'a pas le droit « Valider les formateurs externes ». Tant qu'il n'est pas validé, un formateur ne peut pas être affecté à une séance."
                />

                {trainers.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun formateur en attente de validation.</p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Formateur</th>
                                    <th className="px-3 py-2 font-medium">E-mail</th>
                                    <th className="px-3 py-2 font-medium">Statut</th>
                                    <th className="px-3 py-2 font-medium">DAS</th>
                                    <th className="px-3 py-2 font-medium">Ajouté par</th>
                                    <th className="px-3 py-2 font-medium">
                                        <span className="sr-only">Décision</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {trainers.map((t) => (
                                    <tr key={t.id} className="border-t">
                                        <td className="px-3 py-2 font-medium">{t.label}</td>
                                        <td className="px-3 py-2">{t.email ?? '-'}</td>
                                        <td className="px-3 py-2">{t.status_label}</td>
                                        <td className="px-3 py-2">
                                            {t.das.length > 0 ? t.das.join(', ') : <span className="text-muted-foreground">Aucun</span>}
                                        </td>
                                        <td className="px-3 py-2">
                                            {t.created_by ?? '-'}
                                            {t.created_at && <span className="text-muted-foreground block text-xs">le {t.created_at}</span>}
                                        </td>
                                        <td className="px-3 py-2">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(route('admin.trainer-approvals.approve', t.id), {}, { preserveScroll: true })
                                                    }
                                                >
                                                    <Check className="mr-1 h-4 w-4" /> Valider
                                                </Button>
                                                <Button size="sm" variant="outline" onClick={() => setRefusing(t)}>
                                                    <X className="mr-1 h-4 w-4" /> Refuser
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {refusing && <RefuseDialog trainer={refusing} onClose={() => setRefusing(null)} />}
        </AppLayout>
    );
}
