import { NewRoleDialog, RenameDialog } from '@/components/admin/roles/new-role-dialog';
import { RoleHeader } from '@/components/admin/roles/role-header';
import { RoleList } from '@/components/admin/roles/role-list';
import { RoleModules } from '@/components/admin/roles/role-modules';
import { type RoleColumn, type ScopeOption, type ScreenModule } from '@/components/admin/roles/types';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

interface RolesProps {
    roles: RoleColumn[];
    modules: ScreenModule[];
    scopeOptions: ScopeOption[];
    status?: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rôles et droits', href: '/admin/roles' }];

/** Role opened from the address (?role=), else the first one. */
const initialRole = (roles: RoleColumn[]): string => {
    const asked = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('role');
    return asked && roles.some((r) => r.id === asked) ? asked : (roles[0]?.id ?? '');
};

export default function Roles({ roles, modules, scopeOptions }: RolesProps) {
    const [current, setCurrent] = useState(() => initialRole(roles));
    const [saving, setSaving] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [creating, setCreating] = useState(false);
    const [renaming, setRenaming] = useState<RoleColumn | null>(null);
    // A deleted role leaves the list: fall back on the first one.
    const role = roles.find((r) => r.id === current) ?? roles[0];

    const select = (id: string) => {
        setCurrent(id);
        const url = new URL(window.location.href);
        url.searchParams.set('role', id);
        window.history.replaceState(window.history.state, '', url);
    };

    // Every change goes through here: the server's message (deletion refused, duplicate label...) is shown as is.
    const act = (method: 'post' | 'patch' | 'delete', url: string, data: Record<string, unknown>, key: string | null = null) => {
        setError(null);
        setSaving(key);
        const options = {
            preserveScroll: true,
            preserveState: true,
            onError: (errors: Record<string, string>) => setError(Object.values(errors)[0] ?? 'Action impossible.'),
            onFinish: () => setSaving(null),
        };
        if (method === 'delete') router.delete(url, options);
        else router[method](url, data as never, options);
    };

    const reset = (r: RoleColumn) => {
        const message = r.system
            ? `Revenir aux droits par défaut du rôle ${r.label} ? Les droits et périmètres modifiés pour ce rôle seront annulés.`
            : `Retirer tous les droits du rôle ${r.label} ?`;
        if (window.confirm(message)) act('post', route('admin.roles.reset', r.id), {});
    };
    const remove = (r: RoleColumn) => {
        if (window.confirm(`Supprimer le rôle ${r.label} ? Cette action est définitive.`)) act('delete', route('admin.roles.destroy', r.id), {});
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rôles et droits" />

            <div className="flex min-w-0 flex-col gap-4 p-4">
                <Heading
                    title="Rôles et droits"
                    description="Choisissez un rôle, activez les modules qu'il utilise, puis cochez ce qu'il peut y faire. Chaque changement est enregistré aussitôt."
                />

                {error && (
                    <div role="alert" className="text-destructive border-destructive/30 bg-destructive/10 rounded-md border px-3 py-2 text-sm">
                        {error}
                    </div>
                )}

                <div className="grid gap-6 md:grid-cols-[17rem_1fr]">
                    <RoleList roles={roles} modules={modules} current={role?.id ?? ''} onSelect={select} onCreate={() => setCreating(true)} />

                    {role && (
                        <section aria-labelledby="role-title" className="flex min-w-0 flex-col gap-4">
                            <RoleHeader
                                role={role}
                                busy={saving === `${role.id}:2fa`}
                                onSetDasFromTrainer={(fromTrainer) =>
                                    act('patch', route('admin.roles.modify', role.id), { das_from_trainer: fromTrainer }, `${role.id}:das`)
                                }
                                onSet2fa={(required) =>
                                    act('patch', route('admin.roles.modify', role.id), { requires_2fa: required }, `${role.id}:2fa`)
                                }
                                onRename={() => setRenaming(role)}
                                onReset={() => reset(role)}
                                onDelete={() => remove(role)}
                            />
                            {role.admin && (
                                <p className="text-muted-foreground text-sm">Le rôle Administrateur a tous les droits et ne se modifie pas.</p>
                            )}
                            <RoleModules
                                key={role.id}
                                role={role}
                                modules={modules}
                                scopeOptions={scopeOptions}
                                saving={saving}
                                onToggle={(permission, granted) =>
                                    act('post', route('admin.roles.update', role.id), { permission, granted }, `${role.id}:${permission}`)
                                }
                                onScope={(permission, scope) =>
                                    act('post', route('admin.roles.update', role.id), { permission, scope }, `${role.id}:${permission}`)
                                }
                                onModule={(module, enabled) =>
                                    act('post', route('admin.roles.module', [role.id, module]), { enabled }, `module:${module}`)
                                }
                            />
                        </section>
                    )}
                </div>
            </div>

            <NewRoleDialog open={creating} roles={roles} onClose={() => setCreating(false)} />
            <RenameDialog role={renaming} onClose={() => setRenaming(null)} />
        </AppLayout>
    );
}
