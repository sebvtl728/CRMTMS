import { InfoMeetingEntries } from '@/components/admissions/info-meeting-entries';
import { InfoMeetingFollowUp, type FollowUpMeeting } from '@/components/admissions/info-meeting-follow-up';
import { InfoMeetingQrPanel } from '@/components/admissions/info-meeting-qr';
import { InfoMeetingRegistrations, type RegistrationRow } from '@/components/admissions/info-meeting-registrations';
import { InfoMeetingStatsBand } from '@/components/admissions/info-meeting-stats';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import {
    formatDay,
    type EntryFormFields,
    type InfoMeetingCounts,
    type InfoMeetingDetail,
    type InfoMeetingEntryRow,
    type InfoMeetingStats,
    type TrainingSummaryRow,
} from '@/types/info-meetings';
import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';

export interface ShowProps {
    meeting: InfoMeetingDetail;
    counts: InfoMeetingCounts;
    entries: InfoMeetingEntryRow[];
    entry_form: EntryFormFields | null;
    training_summary: TrainingSummaryRow[];
    link: { url: string; svg: string } | null;
    can_open_link: boolean;
    registrations: RegistrationRow[];
    stats: InfoMeetingStats;
    can_mark_attendance: boolean;
    can_follow_up: boolean;
    follow_up_meetings: FollowUpMeeting[];
    can: { manage: boolean; validate: boolean; id_scan: boolean; send_tests: boolean; delete: boolean };
    status?: string;
}

export default function InfoMeetingShow({
    meeting,
    counts,
    entries,
    entry_form,
    training_summary,
    link,
    can_open_link,
    registrations,
    stats,
    can_mark_attendance,
    can_follow_up,
    follow_up_meetings,
    can,
    status,
}: ShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Infos collectives', href: '/admissions/infos-collectives' },
        { title: meeting.title, href: `/admissions/infos-collectives/${meeting.id}` },
    ];
    const trash = () => {
        if (window.confirm('Mettre cette info collective à la corbeille ?')) router.delete(`/admissions/infos-collectives/${meeting.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={meeting.title} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={meeting.title}
                        description={`${formatDay(meeting.day)}, ${meeting.starts}–${meeting.ends}${meeting.location ? ` · ${meeting.location}` : ''}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        {can.manage && (
                            <Button asChild variant="outline">
                                <Link href={`/admissions/infos-collectives/${meeting.id}/edit`}>
                                    <Pencil className="h-4 w-4" />
                                    Modifier
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button variant="outline" onClick={trash}>
                                <Trash2 className="h-4 w-4" />
                                Corbeille
                            </Button>
                        )}
                    </div>
                </div>
                {status && <p className="text-sm text-green-700">{status}</p>}
                {meeting.trashed && <p className="text-destructive text-sm">Cette info collective est à la corbeille.</p>}

                <dl className="grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-muted-foreground">DAS</dt>
                        <dd>{meeting.das ?? '-'}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Responsable</dt>
                        <dd>{meeting.responsible ?? '-'}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Origine des candidatures</dt>
                        <dd>{meeting.origin ?? '-'}</dd>
                    </div>
                    <div className="sm:col-span-3">
                        <dt className="text-muted-foreground">Formations présentées</dt>
                        <dd className="mt-1 flex flex-wrap gap-1">
                            {meeting.training_list.map((t) => (
                                <Badge key={t.id} variant="secondary">
                                    {t.title}
                                </Badge>
                            ))}
                        </dd>
                    </div>
                </dl>

                <InfoMeetingStatsBand stats={stats} />
                <InfoMeetingQrPanel meetingId={meeting.id} link={link} canOpen={can_open_link} canUpdate={can.manage} />
                <InfoMeetingRegistrations meetingId={meeting.id} rows={registrations} canMark={can_mark_attendance} canUpdate={can.manage} />
                {can_follow_up && (
                    <InfoMeetingFollowUp
                        meetingId={meeting.id}
                        rows={registrations}
                        meetings={follow_up_meetings}
                        canUpdate={can.manage}
                        canSendTests={can.send_tests}
                    />
                )}

                <div className="flex flex-wrap gap-2 text-sm">
                    <Badge variant={counts.pending > 0 ? 'destructive' : 'outline'}>{counts.pending} à vérifier</Badge>
                    <Badge variant="secondary">{counts.validated} validée(s)</Badge>
                    <Badge variant="outline">{counts.discarded} écartée(s)</Badge>
                </div>

                <InfoMeetingEntries
                    meetingId={meeting.id}
                    entries={entries}
                    entryForm={entry_form}
                    trainingSummary={training_summary}
                    live={can_open_link && !meeting.trashed}
                    canAdd={can.manage}
                    canValidate={can.validate}
                    canScan={can.id_scan}
                />
            </div>
        </AppLayout>
    );
}
