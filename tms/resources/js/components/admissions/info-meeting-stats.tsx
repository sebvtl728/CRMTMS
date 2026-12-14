import type { InfoMeetingStats } from '@/types/info-meetings';

/**
 * Figures of an information meeting: who was registered, who came, the
 * records filled in on personal links, the candidatures opened from the
 * records received.
 */
export function InfoMeetingStatsBand({ stats }: { stats: InfoMeetingStats }) {
    const figures: { label: string; value: string }[] = [
        { label: 'Inscrits', value: String(stats.registered) },
        { label: 'Présents', value: String(stats.present) },
        { label: 'Absents', value: String(stats.absent) },
        { label: 'Présence non notée', value: String(stats.unmarked) },
        { label: 'Taux de présence', value: stats.rate === null ? '-' : `${stats.rate} %` },
        { label: 'Fiches remplies', value: String(stats.forms_filled) },
        { label: 'Candidatures par les fiches reçues', value: String(stats.qr_candidatures) },
        { label: 'Tests envoyés (présents)', value: String(stats.tests_sent) },
        { label: 'Entretiens ou admis', value: String(stats.interviews) },
    ];

    return (
        <section aria-label="Bilan de l'info collective" className="grid grid-cols-2 gap-3 rounded-xl border p-4 sm:grid-cols-4 lg:grid-cols-9">
            {figures.map((f) => (
                <div key={f.label} className="grid gap-1">
                    <span className="text-muted-foreground text-xs">{f.label}</span>
                    <span className="text-lg font-semibold tabular-nums">{f.value}</span>
                </div>
            ))}
        </section>
    );
}
