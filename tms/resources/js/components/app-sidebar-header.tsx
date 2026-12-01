import { Breadcrumbs } from '@/components/breadcrumbs';
import { GlobalSearch } from '@/components/crm/global-search';
import { QuickActionButton, QuickActionDialog } from '@/components/crm/quick-action';
import { TodoBell } from '@/components/todo-bell';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    return (
        <header className="bg-background/80 sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b px-6 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:rounded-t-xl md:px-4">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="ml-auto flex shrink-0 items-center gap-2">
                <GlobalSearch />
                <TodoBell />
                <QuickActionButton />
                <QuickActionDialog />
            </div>
        </header>
    );
}
