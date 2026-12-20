import Heading from '@/components/heading';
import { seancePlace, type PlanningSeance } from '@/components/sessions/planning-board';
import { SeanceBooklet, type SeanceBookletData } from '@/components/sessions/seance-booklet';
import { AttendanceDialog } from '@/components/sessions/session-attendance';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDay } from '@/lib/crm';
import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { useState } from 'react';

interface Props {
    seance: PlanningSeance;
    attendance: { present: number; absent: number; missing: number };
    /** null: nobody expected has a centre part, or the user does not follow booklets. */
    booklet: SeanceBookletData | null;
    back: { title: string; href: string };
}

/** « 11 présents, 1 absent, 2 à saisir ». */
function summary({ present, absent, missing }: Props['attendance']): string {
    const parts = [
        present > 0 && `${present} présent${present > 1 ? 's' : ''}`,
        absent > 0 && `${absent} absent${absent > 1 ? 's' : ''}`,
        missing > 0 && `${missing} à saisir`,
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(', ') : 'aucun stagiaire attendu';
}

/** The page of a séance: its attendance, then the booklet of the group. Thought for the phone first. */
export default function SeancePage({ seance, attendance, booklet, back }: Props) {
    const nothingEntered = attendance.present + attendance.absent === 0;
    const [open, setOpen] = useState(false);

    return (
        <AppLayout breadcrumbs={[back, { title: 'Séance', href: route('seances.show', seance.id) }]}>
            <Head title={`Séance du ${formatDay(seance.date)}`} />
            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={seance.module}
                        description={[`${formatDay(seance.date)}, ${seance.start}–${seance.end}`, seance.session.label, seancePlace(seance)]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    {seance.session.href && (
                        <Button asChild variant="outline">
                            <Link href={seance.session.href}>Ouvrir la session</Link>
                        </Button>
                    )}
                </div>
                {seance.status === 'cancelled' && (
                    <p>
                        <Badge variant="destructive">Séance annulée</Badge>
                    </p>
                )}

                <section aria-labelledby="attendance_title" className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-4">
                    <div>
                        <h2 id="attendance_title" className="text-lg font-semibold">
                            Présences
                        </h2>
                        <p className="text-sm">{summary(attendance)}</p>
                    </div>
                    <Button className="h-11" variant={attendance.missing > 0 ? 'default' : 'outline'} onClick={() => setOpen(true)}>
                        <ClipboardCheck className="h-4 w-4" />
                        {nothingEntered ? 'Saisir les présences' : 'Voir ou modifier les présences'}
                    </Button>
                </section>

                {booklet && <SeanceBooklet seanceId={seance.id} booklet={booklet} onAttendance={() => setOpen(true)} />}
            </div>
            <AttendanceDialog
                seanceId={seance.id}
                open={open}
                onClose={(changed) => {
                    setOpen(false);
                    // The text being typed stays: the booklet block only takes its trainees back.
                    if (changed) router.reload({ only: ['attendance', 'booklet'] });
                }}
            />
        </AppLayout>
    );
}
