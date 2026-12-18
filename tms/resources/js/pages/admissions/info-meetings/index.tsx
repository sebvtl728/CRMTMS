import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type Paginated } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { formatDay, type InfoMeetingRow } from '@/types/info-meetings';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';

interface IndexProps {
    meetings: Paginated<InfoMeetingRow>;
    when: 'upcoming' | 'past';
    can: { create: boolean };
    /** DAS the user may switch on or off; null without the right. */
    das_switches: DasSwitch[] | null;
    status?: string;
}

interface DasSwitch {
    id: string;
    label: string;
    enabled: boolean;
}

/** One switch per DAS: a DAS switched off accepts no new information meeting. */
function DasSwitches({ items }: { items: DasSwitch[] }) {
    const [saving, setSaving] = useState<string | null>(null);
    const toggle = (das: DasSwitch, enabled: boolean) => {
        setSaving(das.id);
        router.post(`/admissions/infos-collectives/das/${das.id}`, { enabled }, { preserveScroll: true, onFinish: () => setSaving(null) });
    };

    return (
        <section aria-labelledby="das-switches" className="rounded-xl border p-4">
            <h2 id="das-switches" className="text-sm font-semibold">
                DAS activés
            </h2>
            <p className="text-muted-foreground mt-1 text-sm">
                Un DAS éteint n’accepte plus de nouvelle info collective ; celles déjà prévues restent utilisables.
            </p>
            {items.length === 0 ? (
                <p className="text-muted-foreground mt-3 text-sm">Aucun DAS dans votre périmètre.</p>
            ) : (
                <ul className="mt-3 flex flex-wrap gap-x-6 gap-y-2">
                    {items.map((das) => (
                        <li key={das.id} className="flex items-center gap-2 text-sm">
                            <Switch
                                id={`das-${das.id}`}
                                checked={das.enabled}
                                disabled={saving !== null}
                                onCheckedChange={(checked) => toggle(das, checked)}
                                aria-label={`Infos collectives du DAS ${das.label}`}
                            />
                            <label htmlFor={`das-${das.id}`}>{das.label}</label>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Candidats', href: '/admissions/candidatures' },
    { title: 'Infos collectives', href: '/admissions/infos-collectives' },
];

const WHEN: { value: IndexProps['when']; label: string }[] = [
    { value: 'upcoming', label: 'À venir' },
    { value: 'past', label: 'Passées' },
];

export default function InfoMeetingsIndex({ meetings, when, can, das_switches, status }: IndexProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Infos collectives" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading title="Infos collectives" description="Réunions de présentation des formations d’un DAS et fiches des participants" />
                    {can.create && (
                        <Button asChild>
                            <Link href="/admissions/infos-collectives/create">
                                <Plus className="h-4 w-4" />
                                Nouvelle info collective
                            </Link>
                        </Button>
                    )}
                </div>
                {status && <p className="text-sm text-green-700">{status}</p>}
                {das_switches && <DasSwitches items={das_switches} />}

                <div role="tablist" aria-label="Période" className="flex flex-wrap gap-1 border-b">
                    {WHEN.map((tab) => (
                        <Link
                            key={tab.value}
                            role="tab"
                            aria-selected={when === tab.value}
                            href={`/admissions/infos-collectives?when=${tab.value}`}
                            className={`-mb-px border-b-2 px-3 py-2 text-sm ${when === tab.value ? 'border-primary font-semibold' : 'text-muted-foreground border-transparent'}`}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </div>

                {meetings.data.length === 0 ? (
                    <p className="text-muted-foreground rounded-xl border p-8 text-center text-sm">
                        {when === 'upcoming' ? 'Aucune info collective à venir.' : 'Aucune info collective passée.'}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Date</th>
                                    <th className="px-3 py-2 font-medium">Titre</th>
                                    <th className="px-3 py-2 font-medium">DAS</th>
                                    <th className="px-3 py-2 font-medium">Lieu</th>
                                    <th className="px-3 py-2 font-medium">Responsable</th>
                                    <th className="px-3 py-2 font-medium">Inscrits</th>
                                    <th className="px-3 py-2 font-medium">Présents</th>
                                    <th className="px-3 py-2 font-medium">Absents</th>
                                    <th className="px-3 py-2 font-medium">Fiches</th>
                                </tr>
                            </thead>
                            <tbody>
                                {meetings.data.map((m) => (
                                    <tr key={m.id} className="border-t">
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {formatDay(m.day)}, {m.starts}–{m.ends}
                                        </td>
                                        <td className="px-3 py-2 font-medium">
                                            <Link href={`/admissions/infos-collectives/${m.id}`} className="hover:underline">
                                                {m.title}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-2">{m.das ?? '-'}</td>
                                        <td className="px-3 py-2">{m.location ?? '-'}</td>
                                        <td className="px-3 py-2">{m.responsible ?? '-'}</td>
                                        <td className="px-3 py-2 tabular-nums">{m.attendance.registered}</td>
                                        <td className="px-3 py-2 tabular-nums">{m.attendance.present}</td>
                                        <td className="px-3 py-2 tabular-nums">{m.attendance.absent}</td>
                                        <td className="px-3 py-2">
                                            <div className="flex flex-wrap gap-1">
                                                {m.counts.pending > 0 && <Badge variant="destructive">{m.counts.pending} à vérifier</Badge>}
                                                <Badge variant="secondary">{m.counts.validated} validée(s)</Badge>
                                                {m.counts.discarded > 0 && <Badge variant="outline">{m.counts.discarded} écartée(s)</Badge>}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {meetings.last_page > 1 && (
                    <div className="flex items-center justify-end gap-2 text-sm">
                        <span className="text-muted-foreground">
                            {meetings.from}–{meetings.to} sur {meetings.total}
                        </span>
                        <Button asChild variant="outline" size="sm" disabled={!meetings.prev_page_url}>
                            <Link href={meetings.prev_page_url ?? '#'} aria-label="Page précédente">
                                <ChevronLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <Button asChild variant="outline" size="sm" disabled={!meetings.next_page_url}>
                            <Link href={meetings.next_page_url ?? '#'} aria-label="Page suivante">
                                <ChevronRight className="h-4 w-4" />
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
