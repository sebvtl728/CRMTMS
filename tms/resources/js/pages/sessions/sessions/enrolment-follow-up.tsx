import { TrainingFollowUp, type TrainingFollowUpProps } from '@/components/admissions/training-follow-up';
import Heading from '@/components/heading';
import { IndividualAgenda, type AgendaProps } from '@/components/sessions/individual-agenda';
import { Badge } from '@/components/ui/badge';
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
    /** His follow-up booklet (BookletSummary); null: no « Livret » tab. */
    booklet: BookletSummary | null;
}

interface BookletSummary {
    url: string;
    apprenticeship_url: string | null;
    parts: { centre: boolean; company: boolean; placement: boolean };
    pending: number;
    months: { month: string; label: string; minutes: number; visaed: boolean }[];
}

type Tab = 'agenda' | 'suivi' | 'livret';

const PART_LABELS: Record<keyof BookletSummary['parts'], string> = { centre: 'Centre', company: 'Entreprise', placement: 'Stage' };

/** « Livret » tab: what his booklet holds and the way to it (the booklet itself is filled on its own page). */
function BookletTab({ booklet }: { booklet: BookletSummary }) {
    const parts = (Object.keys(PART_LABELS) as (keyof BookletSummary['parts'])[]).filter((p) => booklet.parts[p]);

    return (
        <section aria-label="Livret" className="grid gap-4 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">Livret de suivi</span>
                    {parts.map((p) => (
                        <Badge key={p} variant="outline">
                            {PART_LABELS[p]}
                        </Badge>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    {booklet.apprenticeship_url && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={booklet.apprenticeship_url}>Livret d’apprentissage</Link>
                        </Button>
                    )}
                    <Button asChild size="sm">
                        <Link href={booklet.url}>Ouvrir le livret</Link>
                    </Button>
                </div>
            </div>
            <p className={booklet.pending > 0 ? 'font-medium' : 'text-muted-foreground'}>
                {booklet.pending === 0
                    ? 'Aucune page du centre à viser.'
                    : `${booklet.pending} page${booklet.pending > 1 ? 's' : ''} du centre à viser (mois terminés).`}
            </p>
            {booklet.months.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {booklet.months.map((m) => (
                        <li key={m.month} className="flex items-center justify-between gap-2 p-2">
                            <span>
                                {m.label}
                                {m.minutes > 0 && <span className="text-muted-foreground"> · {minutesLabel(m.minutes)} au centre</span>}
                            </span>
                            <Badge variant={m.visaed ? 'secondary' : 'outline'}>{m.visaed ? 'Visé' : 'À viser'}</Badge>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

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

/** « Suivi » of a trainee: his agenda (individual planning) and his attendance and signatures. */
export default function EnrolmentFollowUp({ trainee, back, follow_up: followUp, agenda, booklet }: EnrolmentFollowUpProps) {
    const [tab, setTab] = useState<Tab>(() => {
        const asked = new URLSearchParams(window.location.search).get('onglet');

        return asked === 'suivi' ? 'suivi' : asked === 'livret' && booklet ? 'livret' : 'agenda';
    });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sessions', href: route('sessions.index') },
        { title: followUp.session.label, href: back },
        { title: `Suivi de ${trainee.label}`, href: '' },
    ];
    const live = followUp.seances.filter((s) => !s.cancelled);
    const unsigned = followUp.signatures?.filter((s) => !s.signed && s.slot_status !== 'open').length;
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
                            Retour aux stagiaires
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
                    <BookletTab booklet={booklet} />
                ) : tab === 'agenda' ? (
                    <IndividualAgenda agenda={agenda} name={trainee.label} />
                ) : (
                    <TrainingFollowUp followUp={followUp} name={trainee.label} />
                )}
            </div>
        </AppLayout>
    );
}
