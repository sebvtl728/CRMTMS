import { InfoMeetingEntryForm } from '@/components/admissions/info-meeting-entry-form';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { emptyEntry, type EntryData, type EntryFormFields, formatDay } from '@/types/info-meetings';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    state: 'open' | 'submitted' | 'invalid';
    organisme?: string;
    title?: string;
    day?: string;
    form?: EntryFormFields;
}

/**
 * The public form of an information meeting (QR code, no account): the
 * attendee fills in a record, which waits for the manager's check.
 */
export default function PublicInfoMeeting({ state, organisme, title, day, form }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm<EntryData>(emptyEntry());

    if (state === 'invalid' || !form) {
        return (
            <AuthLayout title="Lien invalide ou expiré" description="Ce lien ne fonctionne plus. Adressez-vous à l’animateur de la réunion.">
                <Head title="Info collective" />
            </AuthLayout>
        );
    }

    const heading = `${title ?? 'Info collective'}${organisme ? ` - ${organisme}` : ''}`;

    if (state === 'submitted') {
        return (
            <AuthLayout title={heading} description={day ? formatDay(day) : ''}>
                <Head title="Info collective" />
                <div className="grid gap-4 text-center">
                    <p className="text-base">Merci, votre fiche a bien été transmise.</p>
                    <Button
                        variant="outline"
                        className="h-11"
                        onClick={() => {
                            reset();
                            router.visit(window.location.pathname, { preserveState: false });
                        }}
                    >
                        Remplir une autre fiche
                    </Button>
                </div>
            </AuthLayout>
        );
    }

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(window.location.pathname, { preserveScroll: false });
    };

    return (
        <AuthLayout title={heading} description={day ? `${formatDay(day)} · Votre fiche` : 'Votre fiche'}>
            <Head title="Info collective" />
            <form onSubmit={submit} className="grid gap-6" noValidate>
                <InfoMeetingEntryForm
                    fields={form}
                    data={data}
                    setField={(key, value) => setData(key, value)}
                    errors={errors as Record<string, string | undefined>}
                    withConsent
                />
                <Button type="submit" className="h-11 w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Envoyer ma fiche
                </Button>
            </form>
        </AuthLayout>
    );
}
