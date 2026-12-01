import { TrainingFollowUp, type TrainingFollowUpProps } from '@/components/admissions/training-follow-up';
import Heading from '@/components/heading';
import { FollowUpBooklet, type BookletTab, type FollowUpBookletData } from '@/components/sessions/follow-up-booklet';
import { IndividualAgenda, type AgendaProps } from '@/components/sessions/individual-agenda';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';

interface EnrolmentFollowUpProps {
    trainee: { id: string; label: string };
    /** The trainees step of the session. */
    back: string;
    follow_up: TrainingFollowUpProps;
    agenda: AgendaProps;
    /** His follow-up booklet (BookletView, sub-tab of ?partie=); null: no « Livret » tab. */
    booklet: FollowUpBookletData | null;
    /** Replaces the default trail (« Mes apprenants » for a trainer). */
    breadcrumbs?: BreadcrumbItem[];
}

type Tab = 'agenda' | 'suivi' | 'livret';

/** « 721 h », « 17 h 30 ». */
function minutesLabel(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;

    return m === 0 ? `${h} h` : `${h} h ${String(m).padStart(2, '0')}`;
}

function Figure({ value, label }: { value: string; label: string }) {
    return (
        <div className="bg-muted rounded-lg px-3 py-2">
            <p className="text-lg font-semibold">{value}</p>
            <p className="text-muted-foreground text-xs">{label}</p>
        </div>
    );
}

/** « Suivi » of a trainee: his agenda (individual planning), his attendance and signatures, and his follow-up booklet. */
export default function EnrolmentFollowUp({ trainee, back, follow_up: followUp, agenda, booklet, breadcrumbs: trail }: EnrolmentFollowUpProps) {
    const [tab, setTab] = useState<Tab>(() => {
        const asked = new URLSearchParams(window.location.search).get('onglet');

        return asked === 'suivi' ? 'suivi' : asked === 'livret' && booklet ? 'livret' : 'agenda';
    });
    const breadcrumbs: BreadcrumbItem[] = trail ?? [
        { title: 'Sessions', href: route('sessions.index') },
        { title: followUp.session.label, href: back },
        { title: `Suivi de ${trainee.label}`, href: '' },
    ];
    const live = followUp.seances.filter((s) => !s.cancelled);
    const unsigned = followUp.signatures?.filter((s) => !s.signed && s.slot_status !== 'open').length;
    // A sub-tab of the booklet keeps the page and its « Livret » tab (writes come back here by the same URL).
    const bookletHref = (part: BookletTab) => {
        const url = new URL(window.location.href);
        url.searchParams.set('onglet', 'livret');
        url.searchParams.set('partie', part);

        return url.pathname + url.search;
    };
    const choose = (next: Tab) => {
        setTab(next);
        const url = new URL(window.location.href);
        url.searchParams.set('onglet', next);
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Suivi de ${trainee.label}`} />
            <div className="grid gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading title={`Suivi de ${trainee.label}`} description={followUp.session.label} />
                    <Button asChild variant="outline" size="sm">
                        <Link href={back}>
                            <ArrowLeft className="h-4 w-4" />
                            {trail ? 'Retour à mes apprenants' : 'Retour aux stagiaires'}
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <Figure value={agenda.hours.planned} label={agenda.hours.base_differs ? `prévues (base ${agenda.hours.base})` : 'prévues'} />
                    {followUp.hours && <Figure value={minutesLabel(followUp.hours.realised_minutes)} label="réalisées" />}
                    <Figure value={`${live.filter((s) => s.past).length} / ${live.length}`} label="séances passées" />
                    {unsigned !== undefined && (
                        <Figure value={String(unsigned)} label={unsigned > 1 ? 'demi-journées non signées' : 'demi-journée non signée'} />
                    )}
                </div>

                <div role="tablist" aria-label="Suivi" className="flex gap-5 border-b text-sm">
                    {(
                        [['agenda', 'Agenda'], ['suivi', 'Présences et émargement'], ...(booklet ? ([['livret', 'Livret']] as const) : [])] as const
                    ).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => choose(key)}
                            className={`-mb-px border-b-2 py-2 ${tab === key ? 'border-foreground font-semibold' : 'text-muted-foreground border-transparent'}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'livret' && booklet ? (
                    <FollowUpBooklet booklet={booklet} trainee={trainee.label} hrefFor={bookletHref} only={['booklet']} />
                ) : tab === 'agenda' ? (
                    <IndividualAgenda agenda={agenda} name={trainee.label} />
                ) : (
                    <TrainingFollowUp followUp={followUp} name={trainee.label} />
                )}
            </div>
        </AppLayout>
    );
}
