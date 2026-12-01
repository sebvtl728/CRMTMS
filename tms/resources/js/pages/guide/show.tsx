import { GuideDocument, type GuideDocumentData, type GuideSettingsData } from '@/components/guide/guide-document';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Ma documentation', href: route('guide.show') }];

/** « Ma documentation »: the guide limited to the rights of the signed-in user. */
export default function Show({ document, settings }: { document: GuideDocumentData; settings: GuideSettingsData }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Ma documentation" />
            <div className="max-w-4xl p-4">
                <GuideDocument document={document} settings={settings} />
            </div>
        </AppLayout>
    );
}
