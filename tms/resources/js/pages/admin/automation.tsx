import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Play } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface AutomationProps {
    settings: {
        convocation_days: number;
        day_before: boolean;
        signature_reminder_days: number;
        signature_reminder_max: number;
        certificates: boolean;
        convention_on_quote: boolean;
        booklet: boolean;
        placement_booklet: boolean;
        signing_open: boolean;
        todo_digest: boolean;
    };
    status?: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Automatismes', href: '/admin/automation' }];

/** Administration › Automatismes: what leaves by itself every morning at 7:15, and « Exécuter maintenant ». */
export default function Automation({ settings }: AutomationProps) {
    const { data, setData, transform, put, processing, errors } = useForm({
        convocation_days: String(settings.convocation_days),
        day_before: settings.day_before,
        signature_reminder_days: String(settings.signature_reminder_days),
        signature_reminder_max: String(settings.signature_reminder_max),
        certificates: settings.certificates,
        convention_on_quote: settings.convention_on_quote,
        booklet: settings.booklet,
        placement_booklet: settings.placement_booklet,
        signing_open: settings.signing_open,
        todo_digest: settings.todo_digest,
    });
    const [running, setRunning] = useState(false);
    const number = (v: string) => (v === '' ? null : Number(v));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({
            convocation_days: number(d.convocation_days),
            day_before: d.day_before,
            signature_reminder_days: number(d.signature_reminder_days),
            signature_reminder_max: number(d.signature_reminder_max),
            certificates: d.certificates,
            convention_on_quote: d.convention_on_quote,
            booklet: d.booklet,
            placement_booklet: d.placement_booklet,
            signing_open: d.signing_open,
            todo_digest: d.todo_digest,
        }));
        put(route('admin.automation.update'), { preserveScroll: true });
    };

    const runNow = () => {
        setRunning(true);
        router.post(route('admin.automation.run'), {}, { preserveScroll: true, onFinish: () => setRunning(false) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Automatismes" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Automatismes"
                    description="Ce qui part tout seul chaque matin à 7 h 15 : convocations, rappels de la veille, attestations et relances de signature. Les textes se règlent dans les modèles d'e-mails."
                />

                <form onSubmit={submit} className="flex max-w-xl flex-col gap-6">
                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Convocations</h3>
                        <Label htmlFor="convocation_days">Envoyer les convocations (jours avant le début de la session)</Label>
                        <Input
                            id="convocation_days"
                            inputMode="numeric"
                            className="w-24"
                            value={data.convocation_days}
                            onChange={(e) => setData('convocation_days', e.target.value.replace(/\D/g, ''))}
                        />
                        <p className="text-muted-foreground text-xs">
                            Sessions confirmées seulement. Une session confirmée plus tard reçoit ses convocations le lendemain matin ; la veille du
                            début, plus rien ne part. 0 = désactivé.
                        </p>
                        <InputError message={errors.convocation_days} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Rappel la veille</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox id="day_before" checked={data.day_before} onCheckedChange={(v) => setData('day_before', v === true)} />
                            <Label htmlFor="day_before">Rappeler la journée du lendemain aux stagiaires et aux formateurs</Label>
                        </div>
                        <p className="text-muted-foreground text-xs">Horaires, module et lieu ; jamais de prix ni la liste des autres stagiaires.</p>
                        <InputError message={errors.day_before} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Émargement en ligne</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox id="signing_open" checked={data.signing_open} onCheckedChange={(v) => setData('signing_open', v === true)} />
                            <Label htmlFor="signing_open">Ouvrir chaque matin l'émargement des demi-journées qui ont une séance</Label>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Le formateur n'a plus qu'à afficher le QR code. Une demi-journée déjà ouverte n'est pas touchée ; un oubli se rattrape
                            ensuite par « Faire un rattrapage » dans les présences de la séance.
                        </p>
                        <InputError message={errors.signing_open} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Alertes des responsables</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox id="todo_digest" checked={data.todo_digest} onCheckedChange={(v) => setData('todo_digest', v === true)} />
                            <Label htmlFor="todo_digest">Envoyer chaque matin, du lundi au vendredi, le récapitulatif « À traiter » par e-mail</Label>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Chaque utilisateur qui a des éléments en attente reçoit leur liste et leur nombre, selon ses droits : le responsable d'un
                            DAS pour ses DAS, la direction et Admin (bureau) pour tout l'organisme. Aucun nom de stagiaire dans l'e-mail.
                        </p>
                        <InputError message={errors.todo_digest} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Convention de formation</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="convention_on_quote"
                                checked={data.convention_on_quote}
                                onCheckedChange={(v) => setData('convention_on_quote', v === true)}
                            />
                            <Label htmlFor="convention_on_quote">
                                Émettre et envoyer en signature à la création du dossier depuis un devis signé
                            </Label>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Tout de suite, au nom de qui crée le dossier, pour une entreprise seulement (le contrat d'un particulier s'émet à la
                            main). Le lien de signature part au contact du dossier ; les financements y figurent « sous réserve des accords en cours
                            », l'OPCO demandant souvent la convention signée pour accorder sa prise en charge. Jamais de seconde convention. Désactivé
                            par défaut.
                        </p>
                        <InputError message={errors.convention_on_quote} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Attestations et certificats de réalisation</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox id="certificates" checked={data.certificates} onCheckedChange={(v) => setData('certificates', v === true)} />
                            <Label htmlFor="certificates">Émettre et envoyer automatiquement à la fin de la formation</Label>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Le dernier jour de formation à 13 h 30, aux stagiaires présents (pas notés absents ce jour-là) : les heures de
                            l'après-midi sont comptées comme réalisées. Un stagiaire qui part l'après-midi : annulez puis réémettez ses documents. Les
                            autres (sessions sans séances, stagiaires oubliés) partent le matin qui suit la clôture du mois de fin. Un document annulé
                            à la main n'est jamais refait. Désactivé par défaut.
                        </p>
                        <InputError message={errors.certificates} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Livret d'apprentissage</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox id="booklet" checked={data.booklet} onCheckedChange={(v) => setData('booklet', v === true)} />
                            <Label htmlFor="booklet">Envoyer chaque mois le lien du suivi et relancer les signatures</Label>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Le 1er du mois (ou les jours suivants), le lien du mois écoulé part à chaque apprenti dont le contrat couvre ce mois, sauf
                            si sa page est déjà signée ou si un lien est ouvert ; le lien du tuteur suit sa signature. Rappel à 7 puis 14 jours à qui
                            n'a pas signé, avec un nouveau lien. Les signatures de l'ouverture du livret sont relancées aussi, pour tous les
                            stagiaires. Désactivé par défaut.
                        </p>
                        <InputError message={errors.booklet} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Livret de stage</h3>
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="placement_booklet"
                                checked={data.placement_booklet}
                                onCheckedChange={(v) => setData('placement_booklet', v === true)}
                            />
                            <Label htmlFor="placement_booklet">
                                Envoyer le lien au stagiaire le dernier jour de son stage et relancer les signatures
                            </Label>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Le dernier jour de stage du stagiaire (ses propres dates s'il en a) à 13 h 30, le lien de sa page part à son e-mail, sauf
                            si elle est déjà signée ou si un lien est ouvert ; un oubli est rattrapé pendant 30 jours. Le lien du tuteur suit la
                            signature du stagiaire. Rappel à 7 puis 14 jours à qui n'a pas signé, avec un nouveau lien. Jamais pour un alternant.
                            Désactivé par défaut.
                        </p>
                        <InputError message={errors.placement_booklet} />
                    </section>

                    <section className="grid gap-2 rounded-md border p-4">
                        <h3 className="font-medium">Relance des signatures en attente</h3>
                        <Label htmlFor="signature_reminder_days">Relancer après (jours sans signature)</Label>
                        <Input
                            id="signature_reminder_days"
                            inputMode="numeric"
                            className="w-24"
                            value={data.signature_reminder_days}
                            onChange={(e) => setData('signature_reminder_days', e.target.value.replace(/\D/g, ''))}
                        />
                        <InputError message={errors.signature_reminder_days} />
                        <Label htmlFor="signature_reminder_max">Nombre de relances au plus</Label>
                        <Input
                            id="signature_reminder_max"
                            inputMode="numeric"
                            className="w-24"
                            value={data.signature_reminder_max}
                            onChange={(e) => setData('signature_reminder_max', e.target.value.replace(/\D/g, ''))}
                        />
                        <p className="text-muted-foreground text-xs">
                            Conventions, contrats et devis à signer en ligne. Chaque relance envoie un nouveau lien qui remplace le précédent. 0 jour
                            = désactivé.
                        </p>
                        <InputError message={errors.signature_reminder_max} />
                    </section>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                        <Button type="button" variant="outline" disabled={running} onClick={runNow}>
                            <Play className="h-4 w-4" />
                            Exécuter maintenant
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
