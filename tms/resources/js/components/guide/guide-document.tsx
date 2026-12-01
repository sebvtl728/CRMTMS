import { Button } from '@/components/ui/button';
import { Printer } from 'lucide-react';
import { type ReactNode } from 'react';

export interface GuideSectionData {
    key: string;
    title: string;
    scope_note: string | null;
    html: string;
}

export interface GuideChapterData {
    title: string;
    slug: string;
    sections: GuideSectionData[];
}

export interface GuideDocumentData {
    role: string | null;
    chapters: GuideChapterData[];
}

export interface GuideSettingsData {
    welcome: string;
    contact: string;
}

/** The guide of a role or user: welcome, table of contents and sections. Shared by « Ma documentation » and the administrator's preview. */
export function GuideDocument({ document, settings, banner }: { document: GuideDocumentData; settings: GuideSettingsData; banner?: ReactNode }) {
    const hasMessage = settings.welcome !== '' || settings.contact !== '';
    // The administrator's preview (with a banner) speaks of the previewed rights, never of « vos droits ».
    const preview = banner !== undefined;
    const rights = preview ? 'aux droits actuels' : 'à vos droits actuels';

    return (
        <div className="guide-document flex flex-col gap-6">
            {banner}
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="grid gap-1">
                    <h1 className="text-3xl font-semibold">{preview ? 'Documentation' : 'Ma documentation'}</h1>
                    <p className="text-muted-foreground text-sm">
                        {document.role !== null
                            ? `Cette documentation correspond ${rights} (rôle : ${document.role}).`
                            : `Cette documentation correspond ${rights} (aucun rôle).`}
                    </p>
                </div>
                <Button type="button" variant="outline" className="guide-screen-only" onClick={() => window.print()}>
                    <Printer />
                    Imprimer
                </Button>
            </div>

            {hasMessage && (
                <div className="grid gap-3 rounded-lg border p-4">
                    {settings.welcome !== '' && <p className="whitespace-pre-line">{settings.welcome}</p>}
                    {settings.contact !== '' && <p className="text-muted-foreground whitespace-pre-line">{settings.contact}</p>}
                </div>
            )}

            {document.chapters.length === 0 ? (
                <p className="text-muted-foreground text-sm">
                    {preview
                        ? 'Aucune rubrique ne correspond à ces droits pour le moment.'
                        : 'Aucune rubrique ne correspond à vos droits pour le moment.'}
                </p>
            ) : (
                <>
                    <nav aria-label="Sommaire" className="guide-screen-only grid gap-2">
                        <h2 className="text-lg font-semibold">Sommaire</h2>
                        <ul className="grid gap-1 text-sm">
                            {document.chapters.map((chapter) => (
                                <li key={chapter.slug}>
                                    <a href={`#${chapter.slug}`} className="text-primary hover:underline">
                                        {chapter.title}
                                    </a>
                                    <ul className="text-muted-foreground ml-4 grid gap-0.5">
                                        {chapter.sections.map((section) => (
                                            <li key={section.key}>
                                                <a href={`#${chapter.slug}-${section.key}`} className="hover:underline">
                                                    {section.title}
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    </nav>

                    {document.chapters.map((chapter) => (
                        <section key={chapter.slug} id={chapter.slug} className="guide-chapter grid gap-4">
                            <h2 className="border-b pb-2 text-3xl font-semibold">{chapter.title}</h2>
                            {chapter.sections.map((section) => (
                                <article key={section.key} id={`${chapter.slug}-${section.key}`} className="guide-section grid gap-2">
                                    <h3 className="text-xl font-semibold">{section.title}</h3>
                                    {section.scope_note !== null && <p className="text-muted-foreground text-sm">{section.scope_note}</p>}
                                    <div className="guide-prose" dangerouslySetInnerHTML={{ __html: section.html }} />
                                </article>
                            ))}
                        </section>
                    ))}
                </>
            )}
        </div>
    );
}
