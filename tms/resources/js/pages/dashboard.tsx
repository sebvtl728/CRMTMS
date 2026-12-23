import { ActivityStatsCards, type ActivityStats } from '@/components/crm/activity-stats-cards';
import { OPEN_EVENT } from '@/components/crm/global-search';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatAmount } from '@/lib/crm';
import { canViewCrm } from '@/lib/permissions';
import { formatCentsWhole, formatRate } from '@/lib/revenue';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarClock, Contact, Factory, Gauge, GraduationCap, Search, UserPlus } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Accueil', href: '/dashboard' }];

interface RecentView {
    type: 'organisation' | 'person';
    id: string;
    name: string;
    subtitle: string | null;
    url: string;
}

interface Fiche {
    id: string;
    name: string;
}

interface Meeting {
    id: string;
    type: string | null;
    at: string;
    day: string;
    time: string;
    location: string | null;
    organisation: Fiche | null;
    person: Fiche | null;
    opportunity: Fiche | null;
    /** The viewer may open its fiche (an action handed to him may hang on a fiche out of his scope). */
    fiche_visible: boolean;
}

interface Commercial {
    follow_ups: { overdue: number; today: number };
    pipeline: { weighted_amount: string; count: number; month: string; close_from: string; close_to: string };
    /** Quotes sent this month, accepted among them; rate in %, null when none was sent. */
    quotes: { sent: number; accepted: number; rate: number | null; month: string };
    meetings: Meeting[];
    /** Signed revenue of the month within the user's scope; null without crm.revenue.view. */
    revenue: {
        total_cents: number;
        target_cents: number | null;
        /** Revenue of the DAS that have a target (compared with target_cents). */
        targeted_total_cents: number | null;
        rate: number | null;
        month: string;
        own: boolean;
        /** Totals of the month of other modules' revenue columns (Finance: « Facturé »), each behind its own right. */
        columns: { label: string; total: number; url: string | null }[];
    } | null;
    /** Actions created and done, meetings fixed, per Paris month; null without the right to see the actions. */
    activity_stats: ActivityStats | null;
}

interface StartingSession {
    id: string;
    number: string;
    training: string | null;
    /** « du 16/11/2026 au 18/11/2026 » or « le 23/11/2026 ». */
    dates: string;
    kind_label: string;
    /** « 2 / 8 places » (inter sessions only). */
    places: string | null;
    href: string;
}

interface Props {
    recent_views: RecentView[];
    counters: { organisations: number; people: number } | null;
    commercial: Commercial | null;
    /** « Sessions qui démarrent dans les 7 jours »: null without sessions.sessions.view. */
    sessions_starting: { total: number; rows: StartingSession[] } | null;
    /** « Partenaires » of the month (crm.partners.view). */
    partners?: {
        count: number;
        sale_cents: number;
        margin_cents: number;
        url: string;
        latest: {
            id: string;
            performed_on: string;
            label: string | null;
            partner: string | null;
            client: string | null;
            margin_cents: number;
            actual: boolean;
        }[];
    } | null;
}

function SessionsStarting({ sessions }: { sessions: { total: number; rows: StartingSession[] } }) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between gap-2">
                <CardTitle className="text-xl">Sessions qui démarrent dans les 7 jours</CardTitle>
                <Link href={route('sessions.calendar')} className="text-primary text-sm hover:underline">
                    Calendrier
                </Link>
            </CardHeader>
            <CardContent>
                {sessions.rows.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucune session ne démarre dans les 7 prochains jours.</p>
                ) : (
                    <ul className="divide-y">
                        {sessions.rows.map((session) => (
                            <li key={session.id}>
                                <Link href={session.href} className="hover:bg-muted flex items-start gap-3 rounded-md px-3 py-3">
                                    <GraduationCap className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium break-words">{session.training ?? 'Formation introuvable'}</span>
                                        <span className="text-muted-foreground block text-sm break-words">
                                            {[session.number, session.kind_label, session.places].filter(Boolean).join(' · ')}
                                        </span>
                                    </span>
                                    <span className="text-muted-foreground shrink-0 text-right text-sm">{session.dates}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                {sessions.total > sessions.rows.length && (
                    <p className="text-muted-foreground mt-2 text-sm">
                        {sessions.rows.length} sessions affichées sur {sessions.total} :{' '}
                        <Link href={route('sessions.calendar')} className="underline">
                            voir le calendrier
                        </Link>
                        .
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

/**
 * The page of the meeting: its opportunity, else its person, else its
 * entreprise (the page fiche_visible is about); the planning when the
 * viewer may not open it.
 */
function meetingUrl(meeting: Meeting): string {
    if (!meeting.fiche_visible) return route('crm.planning');
    if (meeting.opportunity) return route('crm.opportunities.show', meeting.opportunity.id);
    if (meeting.person) return route('crm.people.show', meeting.person.id);
    if (meeting.organisation) return route('crm.organisations.show', meeting.organisation.id);

    return route('crm.planning');
}

function NextMeetings({ meetings }: { meetings: Meeting[] }) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between gap-2">
                <CardTitle className="text-xl">Prochains rendez-vous</CardTitle>
                <Link href={route('crm.planning')} className="text-primary text-sm hover:underline">
                    Planning
                </Link>
            </CardHeader>
            <CardContent>
                {meetings.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucun rendez-vous prévu.</p>
                ) : (
                    <ul className="divide-y">
                        {meetings.map((meeting) => (
                            <li key={meeting.id}>
                                <Link href={meetingUrl(meeting)} className="hover:bg-muted flex items-start gap-3 rounded-md px-3 py-3">
                                    <CalendarClock className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium break-words">
                                            {meeting.person?.name ?? meeting.organisation?.name ?? meeting.opportunity?.name ?? '-'}
                                        </span>
                                        <span className="text-muted-foreground block text-sm break-words">
                                            {[meeting.type, meeting.location].filter(Boolean).join(' · ')}
                                        </span>
                                    </span>
                                    <span className="text-muted-foreground shrink-0 text-right text-sm">
                                        {meeting.day}
                                        <br />
                                        {meeting.time}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

const numberFormat = new Intl.NumberFormat('fr-FR');
const percentFormat = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

export default function Dashboard({ recent_views, counters, commercial, sessions_starting, partners }: Props) {
    const { auth } = usePage<SharedData>().props;
    const can = (permission: string) => auth.permissions.includes(permission);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Accueil" />
            <div className="flex flex-1 flex-col gap-8 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-3xl font-semibold">Accueil</h1>
                    <p className="text-muted-foreground">Vos raccourcis et les dernières fiches que vous avez consultées.</p>
                </header>

                {canViewCrm(auth.permissions) && (
                    <section aria-label="Raccourcis" className="flex flex-wrap gap-2">
                        {can('crm.fiches.update') && (
                            <>
                                <Button asChild>
                                    <Link href="/crm/organisations/create">
                                        <Factory /> Nouvelle entreprise
                                    </Link>
                                </Button>
                                <Button asChild variant="secondary">
                                    <Link href="/crm/people/create">
                                        <UserPlus /> Nouveau particulier
                                    </Link>
                                </Button>
                            </>
                        )}
                        {can('crm.dashboards.view') && (
                            <Button asChild variant="outline">
                                <Link href="/crm/dashboards">
                                    <Gauge /> Tableaux de bord
                                </Link>
                            </Button>
                        )}
                        <Button variant="outline" onClick={() => window.dispatchEvent(new Event(OPEN_EVENT))}>
                            <Search /> Rechercher{' '}
                            <kbd className="text-muted-foreground ml-1 hidden rounded border px-1 text-xs sm:inline">Ctrl K</kbd>
                        </Button>
                    </section>
                )}

                {counters !== null && (
                    <section aria-label="Chiffres" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Link
                            href="/crm/organisations"
                            className="focus-visible:ring-ring rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                        >
                            <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                <CardHeader>
                                    <CardDescription>Entreprises</CardDescription>
                                    <CardTitle className="text-[40px] leading-[1.1] tracking-tight">
                                        {numberFormat.format(counters.organisations)}
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                        </Link>
                        <Link href="/crm/people" className="focus-visible:ring-ring rounded-lg focus-visible:ring-2 focus-visible:outline-none">
                            <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                <CardHeader>
                                    <CardDescription>Personnes</CardDescription>
                                    <CardTitle className="text-[40px] leading-[1.1] tracking-tight">{numberFormat.format(counters.people)}</CardTitle>
                                </CardHeader>
                            </Card>
                        </Link>
                        {commercial !== null && (
                            <section aria-label="Mes relances">
                                <Link
                                    href={route('crm.todo')}
                                    className="focus-visible:ring-ring block h-full rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                        <CardHeader>
                                            <CardDescription>Mes relances</CardDescription>
                                            <CardTitle className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                                                <span className={commercial.follow_ups.overdue > 0 ? 'text-red-600 dark:text-red-400' : ''}>
                                                    <span className="text-[40px] leading-[1.1] tracking-tight">
                                                        {numberFormat.format(commercial.follow_ups.overdue)}
                                                    </span>{' '}
                                                    <span className="text-sm font-normal">en retard</span>
                                                </span>
                                                <span>
                                                    <span className="text-[40px] leading-[1.1] tracking-tight">
                                                        {numberFormat.format(commercial.follow_ups.today)}
                                                    </span>{' '}
                                                    <span className="text-sm font-normal">aujourd'hui</span>
                                                </span>
                                            </CardTitle>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            </section>
                        )}
                        {commercial !== null && (
                            <section aria-label="Pipeline pondéré du mois">
                                <Link
                                    href={`${route('crm.opportunities.index')}?${new URLSearchParams({ close_from: commercial.pipeline.close_from, close_to: commercial.pipeline.close_to })}`}
                                    className="focus-visible:ring-ring block h-full rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                        <CardHeader>
                                            <CardDescription>Pipeline pondéré · {commercial.pipeline.month}</CardDescription>
                                            <CardTitle className="text-[40px] leading-[1.1] tracking-tight">
                                                {formatAmount(commercial.pipeline.weighted_amount)}
                                            </CardTitle>
                                            <CardDescription>
                                                {numberFormat.format(commercial.pipeline.count)} opportunité{commercial.pipeline.count > 1 ? 's' : ''}{' '}
                                                en cours, clôture prévue ce mois-ci
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            </section>
                        )}
                        {commercial !== null && (
                            <section aria-label="Devis du mois">
                                <Link
                                    href={route('crm.quotes.index')}
                                    className="focus-visible:ring-ring block h-full rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                        <CardHeader>
                                            <CardDescription>Devis · {commercial.quotes.month}</CardDescription>
                                            <CardTitle className="text-[40px] leading-[1.1] tracking-tight">
                                                {commercial.quotes.rate === null ? '-' : `${percentFormat.format(commercial.quotes.rate)} %`}
                                            </CardTitle>
                                            <CardDescription>
                                                {numberFormat.format(commercial.quotes.sent)} envoyé{commercial.quotes.sent > 1 ? 's' : ''},{' '}
                                                {numberFormat.format(commercial.quotes.accepted)} accepté{commercial.quotes.accepted > 1 ? 's' : ''}
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            </section>
                        )}
                        {commercial?.revenue && (
                            <section aria-label="CA signé du mois">
                                <Link
                                    href={route('crm.revenue.index')}
                                    className="focus-visible:ring-ring block h-full rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                        <CardHeader>
                                            <CardDescription>CA signé · {commercial.revenue.month}</CardDescription>
                                            <CardTitle className="text-[40px] leading-[1.1] tracking-tight">
                                                {formatCentsWhole(commercial.revenue.total_cents)}
                                            </CardTitle>
                                            <CardDescription>
                                                {commercial.revenue.own
                                                    ? 'Vos devis et opportunités'
                                                    : commercial.revenue.target_cents !== null
                                                      ? `Objectif des DAS concernés : ${formatCentsWhole(commercial.revenue.target_cents)}` +
                                                        (commercial.revenue.rate !== null
                                                            ? ` · atteint ${formatRate(commercial.revenue.rate)} (${formatCentsWhole(commercial.revenue.targeted_total_cents)} signés sur ces DAS)`
                                                            : '')
                                                      : 'Devis acceptés et opportunités gagnées'}
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            </section>
                        )}
                        {partners && (
                            <section aria-label="Partenaires du mois">
                                <Link
                                    href={partners.url}
                                    className="focus-visible:ring-ring block h-full rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                        <CardHeader>
                                            <CardDescription>CA partenaires · ce mois</CardDescription>
                                            <CardTitle className="text-[40px] leading-[1.1] tracking-tight">
                                                {formatCentsWhole(partners.margin_cents)}
                                            </CardTitle>
                                            <CardDescription>
                                                {numberFormat.format(partners.count)} mouvement{partners.count > 1 ? 's' : ''} ·{' '}
                                                {formatCentsWhole(partners.sale_cents)} vendus
                                            </CardDescription>
                                        </CardHeader>
                                        {partners.latest.length > 0 && (
                                            <CardContent>
                                                <ul className="grid gap-1 text-sm" aria-label="Derniers mouvements partenaires">
                                                    {partners.latest.map((row) => (
                                                        <li key={row.id} className="flex justify-between gap-2">
                                                            <span className="min-w-0 truncate">
                                                                {row.label}
                                                                {row.client ? ` · ${row.client}` : ''}
                                                            </span>
                                                            <span className="shrink-0 tabular-nums">{formatCentsWhole(row.margin_cents)}</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </CardContent>
                                        )}
                                    </Card>
                                </Link>
                            </section>
                        )}
                        {commercial?.revenue?.columns.map((column) => (
                            <section key={column.label} aria-label={`CA ${column.label.toLowerCase()} du mois`}>
                                <Link
                                    href={column.url ?? route('crm.revenue.index')}
                                    className="focus-visible:ring-ring block h-full rounded-lg focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Card className="bg-muted hover:bg-accent h-full border-transparent transition-colors">
                                        <CardHeader>
                                            <CardDescription>
                                                CA {column.label.toLowerCase()} · {commercial.revenue?.month}
                                            </CardDescription>
                                            <CardTitle className="text-[40px] leading-[1.1] tracking-tight">
                                                {formatCentsWhole(column.total)}
                                            </CardTitle>
                                            <CardDescription>Factures validées ou envoyées moins les avoirs, HT</CardDescription>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            </section>
                        ))}
                    </section>
                )}

                {commercial?.activity_stats && <ActivityStatsCards stats={commercial.activity_stats} />}

                {commercial !== null && <NextMeetings meetings={commercial.meetings} />}

                {sessions_starting && <SessionsStarting sessions={sessions_starting} />}

                {counters !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-xl">Dernières fiches consultées</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {recent_views.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Les fiches que vous ouvrirez apparaîtront ici.</p>
                            ) : (
                                <ul className="divide-y">
                                    {recent_views.map((view) => (
                                        <li key={`${view.type}-${view.id}`}>
                                            <Link href={view.url} className="hover:bg-muted flex items-center gap-3 rounded-md px-3 py-3">
                                                {view.type === 'organisation' ? (
                                                    <Factory className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                                ) : (
                                                    <Contact className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                                )}
                                                <span className="min-w-0 flex-1 truncate font-medium">{view.name}</span>
                                                {view.subtitle && <span className="text-muted-foreground truncate text-sm">{view.subtitle}</span>}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
