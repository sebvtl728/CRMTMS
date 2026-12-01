import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';

/** « À traiter » in the top bar: the bell and its total (same count as the menu), hidden without any source. */
export function TodoBell() {
    const { todo_menu, todo_total } = usePage<SharedData>().props;
    if (!todo_menu) return null;
    const total = todo_total ?? 0;
    const label = total === 0 ? 'À traiter : rien en attente' : `À traiter : ${total} élément${total > 1 ? 's' : ''} en attente`;

    return (
        <Button asChild variant="ghost" size="icon" className="relative" aria-label={label} title={label}>
            <Link href="/a-traiter" prefetch>
                <Bell className="h-5 w-5" />
                {total > 0 && (
                    <span className="bg-destructive absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] leading-none font-semibold text-white">
                        {total > 99 ? '99+' : total}
                    </span>
                )}
            </Link>
        </Button>
    );
}
