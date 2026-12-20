import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

interface Row {
    user_id: string;
    name: string;
    phone_user_id: string | null;
    phone_name: string | null;
    missing: boolean;
    suggested_id: string | null;
}

interface ExtensionsProps {
    error: string | null;
    phoneUsers: { id: string; label: string }[];
    rows: Row[];
    status?: string;
}

const NONE = '__none__';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Connecteurs', href: '/admin/connectors' },
    { title: 'Wazo (téléphonie)', href: '/admin/connectors/wazo' },
    { title: 'Utilisateurs et postes', href: '#' },
];

/** Which user of the Wazo phone system each account is. */
export default function PhoneExtensions({ error, phoneUsers, rows }: ExtensionsProps) {
    // Only the rows changed on this page: the others are never sent.
    const { data, setData, transform, put, processing, errors, reset } = useForm<{ links: { user_id: string; phone_user_id: string | null }[] }>({
        links: [],
    });
    const chosen = (row: Row) => {
        const change = data.links.find((link) => link.user_id === row.user_id);

        return change ? change.phone_user_id : row.phone_user_id;
    };
    const choose = (userId: string, phoneUserId: string | null) =>
        setData('links', [...data.links.filter((link) => link.user_id !== userId), { user_id: userId, phone_user_id: phoneUserId }]);
    const label = (id: string) => phoneUsers.find((phoneUser) => phoneUser.id === id)?.label;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform(({ links }) => ({
            links: links.flatMap((link) => {
                const row = rows.find((candidate) => candidate.user_id === link.user_id);

                return row ? [{ ...link, previous_id: row.phone_user_id }] : [];
            }),
        }));
        put(route('telephonie.extensions.update'), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Utilisateurs et postes" />
            <div className="max-w-4xl p-4">
                <Heading
                    title="Utilisateurs et postes"
                    description="Choisissez l'utilisateur Wazo de chaque compte. Un poste ne peut être relié qu'à un compte."
                />

                {error && (
                    <p role="alert" className="text-destructive mb-4 rounded-md border p-3 text-sm">
                        {error}
                    </p>
                )}

                <form onSubmit={submit} className="grid gap-4">
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr>
                                    <th className="px-3 py-2.5 font-semibold">Compte</th>
                                    <th className="px-3 py-2.5 font-semibold">Utilisateur Wazo</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => {
                                    const value = chosen(row);

                                    return (
                                        <tr key={row.user_id} className="border-t">
                                            <td className="px-3 py-2.5">{row.name}</td>
                                            <td className="px-3 py-2.5">
                                                {error ? (
                                                    (row.phone_name ?? '—')
                                                ) : (
                                                    <div className="grid gap-1">
                                                        <Select
                                                            value={value ?? NONE}
                                                            onValueChange={(selected) => choose(row.user_id, selected === NONE ? null : selected)}
                                                        >
                                                            <SelectTrigger aria-label={`Utilisateur Wazo de ${row.name}`}>
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem value={NONE}>Aucun</SelectItem>
                                                                {row.missing && row.phone_user_id && (
                                                                    <SelectItem value={row.phone_user_id}>{row.phone_name}</SelectItem>
                                                                )}
                                                                {phoneUsers.map((phoneUser) => (
                                                                    <SelectItem key={phoneUser.id} value={phoneUser.id}>
                                                                        {phoneUser.label}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                        {row.missing && value === row.phone_user_id && (
                                                            <p className="text-destructive text-xs">Cet utilisateur n'existe plus sur le standard.</p>
                                                        )}
                                                        {row.suggested_id && value === null && (
                                                            <Button
                                                                type="button"
                                                                variant="link"
                                                                className="h-auto justify-start p-0 text-xs"
                                                                onClick={() => choose(row.user_id, row.suggested_id)}
                                                            >
                                                                Même e-mail : choisir {label(row.suggested_id)}
                                                            </Button>
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    <InputError message={errors.links} />
                    {!error && (
                        <div>
                            <Button type="submit" disabled={processing}>
                                {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                                Enregistrer
                            </Button>
                        </div>
                    )}
                </form>
            </div>
        </AppLayout>
    );
}
