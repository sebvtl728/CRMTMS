import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { ArrowUp, Printer } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';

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
    const hasChapters = document.chapters.length > 0;
    const { activeId, tocPassed } = useGuideScroll(hasChapters);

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
                <div className="grid gap-6 lg:grid-cols-[16rem_minmax(0,1fr)] lg:gap-10">
                    <nav
                        id="sommaire"
                        tabIndex={-1}
                        aria-label="Sommaire"
                        className="guide-screen-only guide-toc grid scroll-mt-4 gap-2 outline-none lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:self-start lg:overflow-y-auto"
                    >
                        <h2 className="text-lg font-semibold">Sommaire</h2>
                        <ul className="grid gap-1 text-sm">
                            {document.chapters.map((chapter) => {
                                const chapterActive = chapter.sections.some((section) => `${chapter.slug}-${section.key}` === activeId);

                                return (
                                    <li key={chapter.slug}>
                                        <a
                                            href={`#${chapter.slug}`}
                                            className={cn('text-primary hover:underline', chapterActive && 'font-semibold')}
                                            aria-current={chapterActive ? 'true' : undefined}
                                        >
                                            {chapter.title}
                                        </a>
                                        <ul className="text-muted-foreground ml-4 grid gap-0.5">
                                            {chapter.sections.map((section) => {
                                                const id = `${chapter.slug}-${section.key}`;
                                                const active = id === activeId;

                                                return (
                                                    <li key={section.key}>
                                                        <a
                                                            href={`#${id}`}
                                                            className={cn('hover:underline', active && 'text-primary font-semibold')}
                                                            aria-current={active ? 'location' : undefined}
                                                        >
                                                            {section.title}
                                                        </a>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>

                    <div className="flex max-w-3xl min-w-0 flex-col gap-6">
                        {document.chapters.map((chapter) => (
                            <section key={chapter.slug} id={chapter.slug} className="guide-chapter grid scroll-mt-4 gap-4">
                                <h2 className="border-b pb-2 text-3xl font-semibold">{chapter.title}</h2>
                                {chapter.sections.map((section) => (
                                    <article key={section.key} id={`${chapter.slug}-${section.key}`} className="guide-section grid scroll-mt-4 gap-2">
                                        <h3 className="text-xl font-semibold">{section.title}</h3>
                                        {section.scope_note !== null && <p className="text-muted-foreground text-sm">{section.scope_note}</p>}
                                        <div className="guide-prose" dangerouslySetInnerHTML={{ __html: section.html }} />
                                        <a href="#sommaire" className="guide-screen-only text-primary text-sm hover:underline lg:hidden">
                                            Retour au sommaire
                                        </a>
                                    </article>
                                ))}
                            </section>
                        ))}
                    </div>

                    {!preview && tocPassed && (
                        <button
                            type="button"
                            aria-label="Retour au sommaire"
                            onClick={backToToc}
                            className="guide-screen-only bg-primary text-primary-foreground focus-visible:ring-ring fixed right-4 bottom-4 z-40 inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none active:scale-95 lg:hidden"
                        >
                            <ArrowUp className="size-4" aria-hidden="true" />
                            Sommaire
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}

function backToToc() {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const toc = window.document.getElementById('sommaire');

    toc?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    toc?.focus({ preventScroll: true });
}

/** Current section (for the sommaire) and whether the sommaire is scrolled out above the viewport (for the floating button). Also keeps the URL hash on the current section. */
function useGuideScroll(enabled: boolean) {
    const [activeId, setActiveId] = useState<string | null>(null);
    const [tocPassed, setTocPassed] = useState(false);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const doc = window.document;
        const articles = Array.from(doc.querySelectorAll<HTMLElement>('.guide-document .guide-section'));
        const visible = new Set<string>();
        let scrolled = false;
        let current: string | null = null;

        // Inertia rewrites the address (without hash) while the page scrolls: write ours once the scroll settles.
        let settle: number | undefined;
        const writeHash = () => {
            if (current !== null && window.location.hash !== `#${current}`) {
                window.history.replaceState(window.history.state, '', `${window.location.pathname}${window.location.search}#${current}`);
            }
        };
        const onScroll = () => {
            scrolled = true;
            window.clearTimeout(settle);
            settle = window.setTimeout(writeHash, 400);
        };
        window.addEventListener('scroll', onScroll, { passive: true });

        const sections = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        visible.add(entry.target.id);
                    } else {
                        visible.delete(entry.target.id);
                    }
                }
                const first = articles.find((article) => visible.has(article.id));
                if (first === undefined || first.id === current) {
                    return;
                }
                current = first.id;
                setActiveId(first.id);
                if (scrolled) {
                    window.clearTimeout(settle);
                    settle = window.setTimeout(writeHash, 400);
                }
            },
            { rootMargin: '-10% 0px -70% 0px' },
        );
        articles.forEach((article) => sections.observe(article));

        const toc = doc.getElementById('sommaire');
        const tocObserver = new IntersectionObserver(([entry]) => {
            setTocPassed(!entry.isIntersecting && entry.boundingClientRect.bottom < 0);
        });
        if (toc !== null) {
            tocObserver.observe(toc);
        }

        return () => {
            window.removeEventListener('scroll', onScroll);
            window.clearTimeout(settle);
            sections.disconnect();
            tocObserver.disconnect();
        };
    }, [enabled]);

    return { activeId, tocPassed };
}
