import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Followup {
    enrolment_id: string;
    person_label: string;
    commitment_id: string;
    commitment_label: string;
    lot_label: string;
    exit_on: string;
    url: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Marchés publics', href: '/marches' },
    { title: 'Suivis à 6 mois', href: '/marches/suivis' },
];

/** Marchés › « Suivis à 6 mois » (M5): the trainees of my commitments whose situation six months after their exit is to record. */
export default function MarchesFollowups({ followups }: { followups: Followup[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Suivis à 6 mois" />
            <div className="flex flex-col gap-4 p-4">
                <Heading
                    title="Suivis à 6 mois"
                    description="Stagiaires des marchés dont vous êtes responsable, sortis depuis 6 mois : prenez de leurs nouvelles et renseignez leur situation dans leur dossier (bouton « Situation » de l'inscription)."
                />
                {followups.length === 0 ? (
                    <div className="text-muted-foreground bg-muted rounded-lg p-8 text-center text-sm">Aucun suivi à renseigner pour le moment.</div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr>
                                    <th className="px-3 py-2.5 font-semibold">Stagiaire</th>
                                    <th className="px-3 py-2.5 font-semibold">Engagement</th>
                                    <th className="px-3 py-2.5 font-semibold">Lot</th>
                                    <th className="px-3 py-2.5 font-semibold">Sortie</th>
                                </tr>
                            </thead>
                            <tbody>
                                {followups.map((f) => (
                                    <tr key={f.enrolment_id} className="hover:bg-muted/60 border-t">
                                        <td className="px-3 py-2.5">
                                            <Link href={f.url} className="text-primary font-semibold hover:underline">
                                                {f.person_label}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <Link href={`/marches/${f.commitment_id}`} className="text-primary hover:underline">
                                                {f.commitment_label}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-2.5">{f.lot_label}</td>
                                        <td className="px-3 py-2.5 tabular-nums">{formatDate(f.exit_on)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
