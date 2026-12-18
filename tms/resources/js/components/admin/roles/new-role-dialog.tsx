import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { type RoleColumn } from './types';

const NONE = 'none';

export function NewRoleDialog({ open, roles, onClose }: { open: boolean; roles: RoleColumn[]; onClose: () => void }) {
    const [label, setLabel] = useState('');
    const [copyFrom, setCopyFrom] = useState(NONE);
    const [requires2fa, setRequires2fa] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setSaving(true);
        setError(null);
        router.post(
            route('admin.roles.store'),
            { label, requires_2fa: requires2fa, copy_from: copyFrom === NONE ? null : copyFrom },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setLabel('');
                    setCopyFrom(NONE);
                    setRequires2fa(true);
                    onClose();
                },
                onError: (errors) => {
                    setError(Object.values(errors)[0] ?? 'Création impossible.');
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Nouveau rôle</DialogTitle>
                        <DialogDescription>
                            Le rôle pourra ensuite être attribué à des utilisateurs depuis la page « Utilisateurs ».
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="role-label">Libellé</Label>
                        <Input id="role-label" value={label} onChange={(e) => setLabel(e.target.value)} maxLength={80} required />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="role-copy">Partir des droits de</Label>
                        <Select value={copyFrom} onValueChange={setCopyFrom}>
                            <SelectTrigger id="role-copy">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>Aucun droit</SelectItem>
                                {roles.map((r) => (
                                    <SelectItem key={r.id} value={r.id}>
                                        {r.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <Label className="flex items-center gap-2 font-normal">
                        <Checkbox checked={requires2fa} onCheckedChange={(c) => setRequires2fa(c === true)} />
                        Double authentification obligatoire
                    </Label>
                    {error && (
                        <p role="alert" className="text-destructive text-sm">
                            {error}
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={saving}>
                            Créer le rôle
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function RenameDialog({ role, onClose }: { role: RoleColumn | null; onClose: () => void }) {
    const [label, setLabel] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setSaving(true);
        setError(null);
        router.patch(
            route('admin.roles.modify', role!.id),
            { label },
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
                onError: (errors) => setError(Object.values(errors)[0] ?? 'Enregistrement impossible.'),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <Dialog open={role !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent
                onOpenAutoFocus={() => {
                    setLabel(role?.label ?? '');
                    setError(null);
                }}
            >
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Renommer le rôle</DialogTitle>
                        <DialogDescription>Le nouveau libellé s'affiche partout où le rôle est cité.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="rename-label">Libellé</Label>
                        <Input id="rename-label" value={label} onChange={(e) => setLabel(e.target.value)} maxLength={80} required />
                    </div>
                    {error && (
                        <p role="alert" className="text-destructive text-sm">
                            {error}
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={saving}>
                            Renommer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
