export type ScopeValue = 'own' | 'das' | 'all' | 'trainer';

export interface RoleColumn {
    id: string;
    label: string;
    system: boolean;
    admin: boolean;
    requires_2fa: boolean;
    /** Double authentification always required (administrator, direction). */
    locked_2fa: boolean;
    /** Its holders take their DAS from their trainer record (no followed DAS of their own). */
    das_from_trainer: boolean;
    users_count: number;
    permissions: string[];
    /** Default rights of a system role (empty for a custom role). */
    defaults: string[];
    scopes: Record<string, ScopeValue>;
    /** Default scopes of a system role (empty for a custom role). */
    default_scopes: Record<string, ScopeValue>;
    /** Sensitive right held without mandatory double authentification (non-blocking). */
    two_factor_warning: string | null;
}

export interface PermissionRow {
    name: string;
    label: string;
    description: string;
    scoped: boolean;
    /** The scopes offered for this right (« Ses séances » for the séances and attendance only). */
    scope_options: ScopeValue[];
    /** Reserved to the administrator, never editable here. */
    locked: boolean;
    /** Administration-level power, worth a second thought before granting it. */
    warning: string | null;
    /** The right this one needs (granted along, revoked with it). */
    requires: string | null;
}

export interface ScreenModule {
    key: string;
    label: string;
    groups: { label: string; permissions: PermissionRow[] }[];
}

export interface ScopeOption {
    value: ScopeValue;
    label: string;
}

/** Rights of a module a role may hold (the locked ones never count). */
export const moduleRights = (module: ScreenModule): PermissionRow[] => module.groups.flatMap((g) => g.permissions).filter((p) => !p.locked);

/** Rights of the module held by the role. */
export const heldRights = (role: RoleColumn, module: ScreenModule): PermissionRow[] =>
    moduleRights(module).filter((p) => role.admin || role.permissions.includes(p.name));
