import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { router } from '@inertiajs/react';

/** « Copier » a template, into its own kind or the other one. */
export function CopyTemplate({ id, kinds, size = 'sm' }: { id: string; kinds: { value: string; label: string }[]; size?: 'sm' | 'default' }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="outline" size={size}>
                    Copier
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {kinds.map((k) => (
                    <DropdownMenuItem
                        key={k.value}
                        onSelect={() => router.post(route('sessions.booklet-templates.duplicate', id), { kind: k.value })}
                    >
                        {k.label}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
