import { InfoMeetingEntryForm } from '@/components/admissions/info-meeting-entry-form';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { emptyEntry, type EntryData, type EntryFormFields, formatDay } from '@/types/info-meetings';
import { Head, useForm } from '@inertiajs/react';
import { CircleAlert, CircleCheck, LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    state: 'open' | 'submitted' | 'invalid';
    organisme?: string;
    title?: string;
    /** Personal link: the candidate's first name, for the greeting. */
    first_name?: string | null;
    /** Personal link: what is already known of the candidate. */
    prefill?: Partial<EntryData>;
    day?: string;
    form?: EntryFormFields;
}

/** The page frame (DESIGN.md): parchment canvas, logo, eyebrow, tight headline. */
function Shell({ eyebrow, title, lead, children }: { eyebrow?: string; title: string; lead?: string; children?: React.ReactNode }) {
    return (
        <div className="bg-muted min-h-svh">
            <Head title="Info collective" />
            <div className="mx-auto grid w-full max-w-xl gap-6 px-4 pt-8 pb-4 sm:pt-12">
                <header className="grid justify-items-center gap-3 text-center">
                    <AppLogoIcon className="size-9" />
                    {eyebrow && <p className="text-muted-foreground text-sm">{eyebrow}</p>}
                    <h1 className="text-[28px] leading-tight font-semibold tracking-tight sm:text-[34px]">{title}</h1>
                    {lead && <p className="text-muted-foreground max-w-md text-[17px] leading-relaxed">{lead}</p>}
                </header>
                {children}
            </div>
        </div>
    );
}

/**
 * The public form of an information meeting (QR code or personal link, no
 * account): the attendee fills in a record on their phone, which waits for
 * the manager's check.
 */
export default function PublicInfoMeeting({ state, organisme, title, day, first_name, prefill, form }: Props) {
    const { data, setData, post, processing, errors, hasErrors } = useForm<EntryData>({ ...emptyEntry(), ...prefill, consent: false });

    const eyebrow = [organisme, day ? formatDay(day) : null].filter(Boolean).join(' · ');

    if (state === 'submitted') {
        return (
            <Shell eyebrow={eyebrow} title={title ?? 'Info collective'}>
                <section className="bg-card grid justify-items-center gap-3 rounded-lg border p-8 text-center">
                    <CircleCheck className="text-primary size-12" aria-hidden="true" />
                    <h2 className="text-[21px] font-semibold tracking-tight">Merci, votre fiche est envoyée</h2>
                    <p className="text-muted-foreground text-[17px] leading-relaxed">
                        L’équipe la vérifie et revient vers vous pour la suite. Vous pouvez fermer cette page.
                    </p>
                </section>
            </Shell>
        );
    }

    if (state === 'invalid' || !form) {
        return (
            <Shell title="Lien invalide ou expiré">
                <section className="bg-card grid justify-items-center gap-3 rounded-lg border p-8 text-center">
                    <CircleAlert className="text-muted-foreground size-12" aria-hidden="true" />
                    <p className="text-muted-foreground text-[17px] leading-relaxed">
                        Ce lien ne fonctionne plus. Adressez-vous à l’animateur de la réunion.
                    </p>
                </section>
            </Shell>
        );
    }

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(window.location.pathname, { preserveScroll: false });
    };

    return (
        <Shell
            eyebrow={eyebrow}
            title={first_name ? `Bonjour ${first_name}` : (title ?? 'Info collective')}
            lead={
                first_name
                    ? `Votre fiche pour ${title ?? 'l’info collective'}. Vérifiez ce que nous savons déjà et complétez le reste : quelques minutes suffisent.`
                    : 'Remplissez votre fiche : quelques minutes suffisent. Les champs marqués * sont obligatoires.'
            }
        >
            <form onSubmit={submit} className="grid gap-4" noValidate>
                <InfoMeetingEntryForm
                    fields={form}
                    data={data}
                    setField={(key, value) => setData(key, value)}
                    errors={errors as Record<string, string | undefined>}
                    withConsent
                    publicLayout
                />
                <div className="bg-muted/80 sticky bottom-0 -mx-4 grid gap-2 px-4 py-3 backdrop-blur">
                    {hasErrors && (
                        <p role="alert" className="text-destructive text-center text-sm">
                            Certains champs sont à corriger : ils sont signalés plus haut.
                        </p>
                    )}
                    <Button type="submit" className="h-12 w-full rounded-full text-[17px] active:scale-95" disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Envoyer ma fiche
                    </Button>
                </div>
            </form>
        </Shell>
    );
}
