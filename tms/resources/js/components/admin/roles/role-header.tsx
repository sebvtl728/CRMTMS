import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { MoreHorizontal } from 'lucide-react';
import { type RoleColumn } from './types';

/** The selected role: name, users, double authentification, actions. */
export function RoleHeader({
    role,
    busy,
    onSet2fa,
    onSetDasFromTrainer,
    onRename,
    onReset,
    onDelete,
}: {
    role: RoleColumn;
    busy: boolean;
    onSet2fa: (required: boolean) => void;
    onSetDasFromTrainer: (fromTrainer: boolean) => void;
    onRename: () => void;
    onReset: () => void;
    onDelete: () => void;
}) {
    return (
        <div className="flex flex-col gap-2">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h2 id="role-title" className="text-lg font-semibold">
                        {role.label}
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        {role.users_count} utilisateur{role.users_count > 1 ? 's' : ''}
                    </p>
                </div>
                {!role.admin && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon" aria-label={`Actions du rôle ${role.label}`}>
                                <MoreHorizontal className="h-4 w-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem onSelect={onRename}>Renommer</DropdownMenuItem>
                            <DropdownMenuItem onSelect={onReset}>Revenir aux droits par défaut</DropdownMenuItem>
                            {!role.system && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={onDelete}>
                                        Supprimer
                                    </DropdownMenuItem>
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={role.requires_2fa || role.admin}
                    disabled={role.locked_2fa || role.admin || busy}
                    onCheckedChange={onSet2fa}
                    aria-label={`Double authentification obligatoire - ${role.label}`}
                />
                Double authentification obligatoire
            </label>
            {(role.locked_2fa || role.admin) && (
                <p className="text-muted-foreground text-sm">La double authentification est toujours obligatoire pour ce rôle.</p>
            )}
            {role.two_factor_warning && <p className="text-destructive text-sm">{role.two_factor_warning}</p>}
            {!role.admin && (
                <>
                    <label className="flex items-center gap-2 text-sm">
                        <Switch
                            checked={role.das_from_trainer}
                            disabled={busy}
                            onCheckedChange={onSetDasFromTrainer}
                            aria-label={`DAS pris sur la fiche formateur - ${role.label}`}
                        />
                        DAS pris sur la fiche formateur
                    </label>
                    <p className="text-muted-foreground text-sm">
                        {role.das_from_trainer
                            ? 'Les DAS de ce rôle viennent de la fiche formateur (gérée par le responsable de DAS) ; rien à choisir sur la page Utilisateurs.'
                            : 'Les DAS suivis de ce rôle se choisissent sur la page Utilisateurs.'}
                    </p>
                </>
            )}
        </div>
    );
}
