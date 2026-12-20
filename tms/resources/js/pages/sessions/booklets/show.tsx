import Heading from '@/components/heading';
import { FollowUpBooklet, type BookletTab, type FollowUpBookletData } from '@/components/sessions/follow-up-booklet';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface Props extends FollowUpBookletData {
    trainee: string;
    training: string | null;
}

/** Formation › Livrets › a trainee: his follow-up booklet (same component as the « Livret » tab of his « Suivi » page). */
export default function BookletShow({ trainee, training, ...booklet }: Props) {
    const base = route('sessions.booklets.show', [booklet.dossier_id, booklet.person_id]);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Livrets', href: '/livrets' },
        { title: trainee, href: base },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Livret de ${trainee}`} />
            <div className="flex flex-col gap-6 p-4">
                <Heading title={`Livret de ${trainee}`} description={training ?? undefined} />
                <FollowUpBooklet
                    booklet={booklet}
                    trainee={trainee}
                    hrefFor={(t: BookletTab) => `${base}?partie=${t}`}
                    only={['tabs', 'tab', 'opening', 'months', 'grid', 'company', 'centre', 'parts']}
                />
            </div>
        </AppLayout>
    );
}
