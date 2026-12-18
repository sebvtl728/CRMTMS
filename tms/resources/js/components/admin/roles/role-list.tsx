import { cn } from '@/lib/utils';
import { Plus } from 'lucide-react';
import { heldRights, type RoleColumn, type ScreenModule } from './types';

/** The roles, one button each; under the name, the modules the role uses. */
export function RoleList({
    roles,
    modules,
    current,
    onSelect,
    onCreate,
}: {
    roles: RoleColumn[];
    modules: ScreenModule[];
    current: string;
    onSelect: (id: string) => void;
    onCreate: () => void;
}) {
    return (
        <nav aria-label="Rôles" className="flex flex-col gap-0.5 md:sticky md:top-4 md:self-start">
            {roles.map((role) => {
                const active = modules.filter((m) => heldRights(role, m).length > 0).map((m) => m.label);
                return (
                    <button
                        key={role.id}
                        type="button"
                        aria-current={role.id === current ? 'page' : undefined}
                        onClick={() => onSelect(role.id)}
                        className={cn(
                            'flex flex-col rounded-md px-2 py-1.5 text-left text-sm transition-colors',
                            role.id === current ? 'bg-muted text-primary font-semibold' : 'text-foreground hover:bg-muted',
                        )}
                    >
                        <span>{role.label}</span>
                        <span className="text-muted-foreground text-xs font-normal">{active.length > 0 ? active.join(' · ') : 'Aucun module'}</span>
                    </button>
                );
            })}
            <button
                type="button"
                onClick={onCreate}
                className="text-primary hover:bg-muted mt-2 flex items-center gap-1 rounded-md px-2 py-1.5 text-left text-sm"
            >
                <Plus className="h-4 w-4" aria-hidden />
                Nouveau rôle
            </button>
        </nav>
    );
}
