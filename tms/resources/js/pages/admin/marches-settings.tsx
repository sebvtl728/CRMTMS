import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    settings: { ending_notice_days: number; tender_notice_days: number };
    status?: string | null;
}

export default function MarchesSettings({ settings, status }: Props) {
    const form = useForm({ ending_notice_days: String(settings.ending_notice_days), tender_notice_days: String(settings.tender_notice_days) });

    return (
        <AppLayout breadcrumbs={[{ title: 'Réglages des marchés publics', href: '/admin/marches-settings' }]}>
            <Head title="Réglages des marchés publics" />
            <div className="flex max-w-2xl flex-col gap-6 p-4">
                <h1 className="text-xl font-semibold">Réglages des marchés publics</h1>
                {status && <p className="text-muted-foreground text-sm">{status}</p>}
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put('/admin/marches-settings');
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="ending_notice_days">Prévenir de la fin d'un marché ou d'un bon de commande (jours avant)</Label>
                        <Input
                            id="ending_notice_days"
                            type="number"
                            min={1}
                            max={365}
                            className="w-32"
                            value={form.data.ending_notice_days}
                            onChange={(e) => form.setData('ending_notice_days', e.target.value)}
                        />
                        <p className="text-muted-foreground text-sm">Le responsable du marché le voit dans « À traiter » ; 30 jours par défaut.</p>
                        <InputError message={form.errors.ending_notice_days} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="tender_notice_days">Prévenir de la date limite d'un appel d'offres (jours avant)</Label>
                        <Input
                            id="tender_notice_days"
                            type="number"
                            min={1}
                            max={60}
                            className="w-32"
                            value={form.data.tender_notice_days}
                            onChange={(e) => form.setData('tender_notice_days', e.target.value)}
                        />
                        <p className="text-muted-foreground text-sm">
                            Le responsable de l'appel d'offres le voit dans « À traiter » ; 7 jours par défaut. Les e-mails partent 7 puis 2 jours
                            avant.
                        </p>
                        <InputError message={form.errors.tender_notice_days} />
                    </div>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            Enregistrer
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
