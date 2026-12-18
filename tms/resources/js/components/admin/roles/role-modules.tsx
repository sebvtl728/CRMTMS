import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { ChevronDown, ChevronRight, Lock } from 'lucide-react';
import { useState } from 'react';
import { heldRights, moduleRights, type PermissionRow, type RoleColumn, type ScopeOption, type ScreenModule } from './types';

/** The five modules of a role: a switch each, the fine rights of the open one. */
export function RoleModules({
    role,
    modules,
    scopeOptions,
    saving,
    onToggle,
    onScope,
    onModule,
}: {
    role: RoleColumn;
    modules: ScreenModule[];
    scopeOptions: ScopeOption[];
    saving: string | null;
    onToggle: (permission: string, granted: boolean) => void;
    onScope: (permission: string, scope: string) => void;
    onModule: (module: string, enabled: boolean) => void;
}) {
    // One module open at a time: the first the role uses, else the first one.
    const [open, setOpen] = useState<string | null>(() => (modules.find((m) => heldRights(role, m).length > 0) ?? modules[0])?.key ?? null);
    const [disabling, setDisabling] = useState<ScreenModule | null>(null);
    const fixed = role.admin;

    return (
        <div className="flex flex-col gap-2">
            {modules.map((module) => {
                const total = moduleRights(module).length;
                const held = heldRights(role, module).length;
                const expanded = open === module.key;
                return (
                    <section key={module.key} className="rounded-lg border">
                        <div className="flex items-center gap-3 px-4 py-3">
                            <Switch
                                checked={held > 0}
                                disabled={fixed || total === 0 || saving === `module:${module.key}`}
                                aria-label={`Module ${module.label} - ${role.label}`}
                                onCheckedChange={(on) => (on ? onModule(module.key, true) : setDisabling(module))}
                            />
                            <button
                                type="button"
                                aria-expanded={expanded}
                                onClick={() => setOpen(expanded ? null : module.key)}
                                className="flex flex-1 items-center justify-between gap-2 text-left"
                            >
                                <span className="font-semibold">{module.label}</span>
                                <span className="text-muted-foreground flex items-center gap-2 text-sm">
                                    {held} droit{held > 1 ? 's' : ''} sur {total}
                                    {expanded ? <ChevronDown className="h-4 w-4" aria-hidden /> : <ChevronRight className="h-4 w-4" aria-hidden />}
                                </span>
                            </button>
                        </div>
                        {expanded && (
                            <div className="flex flex-col gap-4 border-t px-4 py-3">
                                {module.groups.map((group) => (
                                    <div key={group.label} className="flex flex-col gap-1">
                                        <h3 className="text-sm font-semibold">{group.label}</h3>
                                        <ul className="divide-y">
                                            {group.permissions.map((p) => (
                                                <PermissionLine
                                                    key={p.name}
                                                    role={role}
                                                    permission={p}
                                                    scopeOptions={scopeOptions}
                                                    busy={saving === `${role.id}:${p.name}`}
                                                    onToggle={onToggle}
                                                    onScope={onScope}
                                                />
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                );
            })}

            <Dialog open={disabling !== null} onOpenChange={(o) => !o && setDisabling(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Désactiver le module {disabling?.label} ?</DialogTitle>
                        <DialogDescription>
                            Retirer les {disabling ? heldRights(role, disabling).length : 0} droits du module {disabling?.label} au rôle {role.label}{' '}
                            ?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDisabling(null)}>
                            Annuler
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                if (disabling) onModule(disabling.key, false);
                                setDisabling(null);
                            }}
                        >
                            Retirer
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function PermissionLine({
    role,
    permission: p,
    scopeOptions,
    busy,
    onToggle,
    onScope,
}: {
    role: RoleColumn;
    permission: PermissionRow;
    scopeOptions: ScopeOption[];
    busy: boolean;
    onToggle: (permission: string, granted: boolean) => void;
    onScope: (permission: string, scope: string) => void;
}) {
    const granted = role.admin || role.permissions.includes(p.name);
    const fixed = role.admin || p.locked;
    // A system role's right differs from its defaults by being held or, held both ways, by its scope.
    const changed =
        role.system &&
        !role.admin &&
        (granted !== role.defaults.includes(p.name) ||
            (granted && p.scoped && (role.scopes[p.name] ?? 'all') !== (role.default_scopes[p.name] ?? 'all')));
    const id = `right-${role.id}-${p.name}`;

    return (
        <li className="flex flex-wrap items-start gap-3 py-2" data-changed={changed ? 'true' : undefined}>
            <Checkbox
                id={id}
                checked={granted}
                disabled={fixed || busy}
                onCheckedChange={(c) => onToggle(p.name, c === true)}
                aria-label={`${p.label} - ${role.label}`}
                className="mt-0.5"
            />
            <div className="min-w-0 flex-1">
                <label htmlFor={id} className="flex items-center gap-2 text-sm">
                    {p.label}
                    {fixed && <Lock className="text-muted-foreground h-3.5 w-3.5" aria-hidden />}
                    {changed && <Badge variant="secondary">Modifié</Badge>}
                </label>
                <p className="text-muted-foreground text-sm">{p.description}</p>
                {p.warning && <p className="text-destructive text-sm">{p.warning}</p>}
            </div>
            {p.scoped && (
                <Select value={role.scopes[p.name] ?? 'all'} disabled={fixed || !granted || busy} onValueChange={(scope) => onScope(p.name, scope)}>
                    <SelectTrigger className="h-8 w-44 text-sm" aria-label={`Périmètre de ${p.label} - ${role.label}`}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {scopeOptions
                            .filter((o) => p.scope_options.includes(o.value))
                            .map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                    </SelectContent>
                </Select>
            )}
        </li>
    );
}
