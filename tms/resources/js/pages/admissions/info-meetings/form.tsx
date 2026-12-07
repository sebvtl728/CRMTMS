import { OptionSelect } from '@/components/admissions/fields';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type InfoMeetingForm, type InfoMeetingOptions } from '@/types/info-meetings';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

interface FormProps {
    meeting: InfoMeetingForm | null;
    defaults: { origin_id: string | null; responsible_user_id: string } | null;
    options: InfoMeetingOptions;
}

function split(value: string | undefined): [string, string] {
    if (!value) return ['', ''];
    const [day, time] = value.split(' ');
    return [day ?? '', time ?? ''];
}

export default function InfoMeetingFormPage({ meeting, defaults, options }: FormProps) {
    const [startDay, startTime] = split(meeting?.starts_at);
    const [, endTime] = split(meeting?.ends_at);
    const { data, setData, post, put, processing, errors, transform } = useForm({
        title: meeting?.title ?? '',
        day: startDay,
        start: startTime || '14:00',
        end: endTime || '16:00',
        location: meeting?.location ?? '',
        das_id: meeting?.das_id ?? '',
        origin_id: meeting?.origin_id ?? defaults?.origin_id ?? null,
        responsible_user_id: meeting?.responsible_user_id ?? defaults?.responsible_user_id ?? null,
        training_ids: meeting?.training_ids ?? ([] as string[]),
    });
    const trainings = options.training_options.filter((t) => t.das_id === data.das_id || data.training_ids.includes(t.value));

    transform((d) => ({
        title: d.title,
        starts_at: `${d.day} ${d.start}`,
        ends_at: `${d.day} ${d.end}`,
        location: d.location,
        das_id: d.das_id,
        origin_id: d.origin_id,
        responsible_user_id: d.responsible_user_id,
        training_ids: d.training_ids,
    }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (meeting) put(`/admissions/infos-collectives/${meeting.id}`);
        else post('/admissions/infos-collectives');
    };

    const toggle = (id: string, on: boolean) => setData('training_ids', on ? [...data.training_ids, id] : data.training_ids.filter((t) => t !== id));

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Infos collectives', href: '/admissions/infos-collectives' },
        meeting
            ? { title: meeting.title, href: `/admissions/infos-collectives/${meeting.id}` }
            : { title: 'Nouvelle info collective', href: '/admissions/infos-collectives/create' },
    ];
    const err = errors as Record<string, string | undefined>;
    const trainingError = err.training_ids ?? Object.entries(err).find(([k]) => k.startsWith('training_ids.'))?.[1];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={meeting ? 'Modifier l’info collective' : 'Nouvelle info collective'} />
            <form onSubmit={submit} className="flex max-w-3xl flex-col gap-6 p-4">
                <Heading title={meeting ? 'Modifier l’info collective' : 'Nouvelle info collective'} />

                <div className="grid gap-1">
                    <Label htmlFor="title">Titre</Label>
                    <Input id="title" value={data.title} maxLength={150} onChange={(e) => setData('title', e.target.value)} />
                    <InputError message={errors.title} />
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="grid gap-1">
                        <Label htmlFor="day">Date</Label>
                        <Input id="day" type="date" value={data.day} onChange={(e) => setData('day', e.target.value)} />
                        <InputError message={err.starts_at} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="start">Début</Label>
                        <Input id="start" type="time" value={data.start} onChange={(e) => setData('start', e.target.value)} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="end">Fin</Label>
                        <Input id="end" type="time" value={data.end} onChange={(e) => setData('end', e.target.value)} />
                        <InputError message={err.ends_at} />
                    </div>
                </div>

                <div className="grid gap-1">
                    <Label htmlFor="location">Lieu</Label>
                    <Input id="location" value={data.location} maxLength={200} onChange={(e) => setData('location', e.target.value)} />
                    <InputError message={errors.location} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <OptionSelect
                        id="das_id"
                        label="DAS"
                        value={data.das_id || null}
                        options={options.das}
                        disabled={meeting?.das_locked}
                        onChange={(v) =>
                            setData((d) => ({
                                ...d,
                                das_id: v ?? '',
                                training_ids: d.training_ids.filter((id) => options.training_options.find((t) => t.value === id)?.das_id === v),
                            }))
                        }
                        error={errors.das_id}
                    />
                    <OptionSelect
                        id="origin_id"
                        label="Origine donnée aux candidatures"
                        value={data.origin_id}
                        options={options.origins}
                        onChange={(v) => setData('origin_id', v)}
                        error={errors.origin_id}
                    />
                    <OptionSelect
                        id="responsible_user_id"
                        label="Responsable"
                        value={data.responsible_user_id}
                        options={options.users}
                        onChange={(v) => setData('responsible_user_id', v)}
                        error={errors.responsible_user_id}
                    />
                </div>
                {meeting?.das_locked && <p className="text-muted-foreground text-sm">Le DAS ne change plus : une fiche a déjà été validée.</p>}

                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">Formations présentées</legend>
                    {data.das_id === '' ? (
                        <p className="text-muted-foreground text-sm">Choisissez d’abord le DAS.</p>
                    ) : trainings.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Aucune formation active dans ce DAS.</p>
                    ) : (
                        trainings.map((t) => (
                            <label key={t.value} className="flex items-center gap-2 text-sm">
                                <Checkbox checked={data.training_ids.includes(t.value)} onCheckedChange={(c) => toggle(t.value, c === true)} />
                                {t.label}
                            </label>
                        ))
                    )}
                    <InputError message={trainingError} />
                </fieldset>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        Enregistrer
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={meeting ? `/admissions/infos-collectives/${meeting.id}` : '/admissions/infos-collectives'}>Annuler</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
