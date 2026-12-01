import { GuideDocument, type GuideDocumentData, type GuideSettingsData } from '@/components/guide/guide-document';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RoleRow {
    id: string;
    label: string;
    active_users: number;
}

interface UserRow {
    id: string;
    name: string;
    role: string | null;
}

interface GuideAdminProps {
    roles: RoleRow[];
    users: UserRow[];
    settings: GuideSettingsData;
    preview: { document: GuideDocumentData; banner: string } | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Documentation', href: '/admin/guide' }];

const textareaClass = 'border-input bg-background focus:ring-ring w-full rounded-md border px-3 py-2 text-sm focus:ring-2 focus:outline-hidden';

/** Administration › Documentation: welcome text, preview of what a role or a user sees, and sending. */
export default function GuideAdmin({ roles, users, settings, preview }: GuideAdminProps) {
    const { data, setData, put, processing, errors } = useForm({ welcome: settings.welcome, contact: settings.contact });
    const [previewRole, setPreviewRole] = useState('');
    const [previewUser, setPreviewUser] = useState('');
    const [sendUser, setSendUser] = useState('');
    const [sendRole, setSendRole] = useState('');
    const [confirmRole, setConfirmRole] = useState(false);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const role = roles.find((r) => r.id === sendRole);

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('admin.guide.settings'), { preserveScroll: true });
    };

    const show = (query: { role?: string; user?: string }) =>
        router.get(route('admin.guide.index'), query, { preserveScroll: true, preserveState: true, replace: true });

    const send = (url: string, onDone?: () => void) => {
        setSending(true);
        setError(null);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onError: (errors) => setError(Object.values(errors)[0] ?? 'Envoi impossible.'),
                onSuccess: onDone,
                onFinish: () => {
                    setSending(false);
                    setConfirmRole(false);
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Documentation" />
            <div className="flex flex-col gap-8 p-4">
                <Heading
                    title="Documentation"
                    description="Le guide d'utilisation de chaque utilisateur est limité à ce que son rôle lui permet de faire. Réglez ici le mot d'accueil, vérifiez ce que voit un rôle et envoyez le lien."
                />

                <form onSubmit={save} className="flex max-w-xl flex-col gap-4">
                    <h3 className="text-base font-semibold">Mot d'accueil et contact</h3>
                    <div className="grid gap-2">
                        <Label htmlFor="guide-welcome">Mot d'accueil</Label>
                        <textarea
                            id="guide-welcome"
                            rows={4}
                            maxLength={2000}
                            className={textareaClass}
                            value={data.welcome}
                            onChange={(e) => setData('welcome', e.target.value)}
                        />
                        <InputError message={errors.welcome} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="guide-contact">Contact pour toute question</Label>
                        <Input id="guide-contact" maxLength={300} value={data.contact} onChange={(e) => setData('contact', e.target.value)} />
                        <InputError message={errors.contact} />
                    </div>
                    <div>
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                    </div>
                </form>

                <section className="flex flex-col gap-4">
                    <h3 className="text-base font-semibold">Envoyer la documentation</h3>
                    {error && (
                        <div role="alert" className="text-destructive text-sm font-medium">
                            {error}
                        </div>
                    )}
                    <div className="grid max-w-3xl gap-4 md:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="send-user">À un utilisateur</Label>
                            <Select value={sendUser} onValueChange={setSendUser}>
                                <SelectTrigger id="send-user">
                                    <SelectValue placeholder="Choisir un utilisateur" />
                                </SelectTrigger>
                                <SelectContent>
                                    {users.map((u) => (
                                        <SelectItem key={u.id} value={u.id}>
                                            {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={sendUser === '' || sending}
                                    onClick={() => send(route('admin.guide.send-user', sendUser))}
                                >
                                    <Send className="h-4 w-4" />
                                    Envoyer
                                </Button>
                            </div>
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="send-role">À tout un rôle</Label>
                            <Select value={sendRole} onValueChange={setSendRole}>
                                <SelectTrigger id="send-role">
                                    <SelectValue placeholder="Choisir un rôle" />
                                </SelectTrigger>
                                <SelectContent>
                                    {roles.map((r) => (
                                        <SelectItem key={r.id} value={r.id}>
                                            {r.label} ({r.active_users})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={role === undefined || role.active_users === 0 || sending}
                                    onClick={() => setConfirmRole(true)}
                                >
                                    <Send className="h-4 w-4" />
                                    Envoyer au rôle
                                </Button>
                            </div>
                        </div>
                    </div>
                </section>

                <section className="flex flex-col gap-4">
                    <h3 className="text-base font-semibold">Aperçu</h3>
                    <div className="grid max-w-3xl gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="preview-role">Documentation d'un rôle</Label>
                            <Select
                                value={previewRole}
                                onValueChange={(v) => {
                                    setPreviewRole(v);
                                    setPreviewUser('');
                                    show({ role: v });
                                }}
                            >
                                <SelectTrigger id="preview-role">
                                    <SelectValue placeholder="Choisir un rôle" />
                                </SelectTrigger>
                                <SelectContent>
                                    {roles.map((r) => (
                                        <SelectItem key={r.id} value={r.id}>
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="preview-user">Documentation d'un utilisateur</Label>
                            <Select
                                value={previewUser}
                                onValueChange={(v) => {
                                    setPreviewUser(v);
                                    setPreviewRole('');
                                    show({ user: v });
                                }}
                            >
                                <SelectTrigger id="preview-user">
                                    <SelectValue placeholder="Choisir un utilisateur" />
                                </SelectTrigger>
                                <SelectContent>
                                    {users.map((u) => (
                                        <SelectItem key={u.id} value={u.id}>
                                            {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    {preview && (
                        <div className="max-w-4xl rounded-lg border p-4">
                            <GuideDocument
                                document={preview.document}
                                settings={data}
                                banner={
                                    <p role="status" className="bg-muted rounded-md px-3 py-2 text-sm font-medium">
                                        {preview.banner}
                                    </p>
                                }
                            />
                        </div>
                    )}
                </section>
            </div>

            <Dialog open={confirmRole} onOpenChange={setConfirmRole}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Envoyer la documentation</DialogTitle>
                        <DialogDescription>
                            Envoyer la documentation à {role?.active_users} utilisateur(s) actif(s) du rôle {role?.label} ?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmRole(false)}>
                            Annuler
                        </Button>
                        <Button disabled={sending} onClick={() => send(route('admin.guide.send-role', sendRole), () => setConfirmRole(false))}>
                            Envoyer
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
