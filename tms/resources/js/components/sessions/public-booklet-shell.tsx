import AppLogoIcon from '@/components/app-logo-icon';
import { Head } from '@inertiajs/react';

/** The frame of the public pages of the follow-up booklet links (no account): logo, title, subtitle. */
export function PublicBookletShell({ title, subtitle, children }: { title: string; subtitle?: string; children: React.ReactNode }) {
    return (
        <div className="bg-background min-h-svh px-4 py-6">
            <Head title={title} />
            <main className="mx-auto flex w-full max-w-3xl flex-col gap-6">
                <header className="flex items-center gap-3">
                    <AppLogoIcon className="size-8 fill-current" />
                    <div>
                        <h1 className="text-xl font-semibold">{title}</h1>
                        {subtitle && <p className="text-muted-foreground text-sm">{subtitle}</p>}
                    </div>
                </header>
                {children}
            </main>
        </div>
    );
}
