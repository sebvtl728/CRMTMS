import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Copy, KeyRound, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface ApiFunction {
    key: string;
    label: string;
    description: string;
    method: string;
    path: string;
    on: boolean;
}

interface Organisation {
    id: string;
    label: string;
}

interface ApiKeyRow {
    id: string;
    name: string;
    prefix: string;
    functions: string[];
    prescriber: Organisation | null;
    last_used_at: string | null;
    created_at: string;
    revoked_at: string | null;
}

interface CallRow {
    id: string;
    at: string;
    key_name: string | null;
    function_label: string | null;
    path: string;
    status: number;
    duration_ms: number;
    items: number;
}

interface Props {
    base_url: string;
    functions: ApiFunction[];
    keys: ApiKeyRow[];
    calls: CallRow[];
    filters: { key: string | null; function: string | null; status: string | null };
    origin_id: string | null;
    origin_options: { id: string; label: string }[];
    new_secret: { name: string; secret: string } | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'API', href: '/admin/api' }];

const ALL = 'tous';

function FunctionsSection({ functions, baseUrl }: { functions: ApiFunction[]; baseUrl: string }) {
    const [saving, setSaving] = useState<string | null>(null);
    const toggle = (fn: ApiFunction, on: boolean) => {
        setSaving(fn.key);
        router.put(route('admin.api.functions.update', fn.key), { on }, { preserveScroll: true, onFinish: () => setSaving(null) });
    };

    return (
        <section aria-labelledby="api-functions" className="flex flex-col gap-3">
            <h3 id="api-functions" className="text-base font-semibold">
                Fonctions
            </h3>
            <p className="text-muted-foreground text-sm">
                Une fonction éteinte est fermée pour toutes les clés. Adresse de l'API : <code className="text-foreground">{baseUrl}</code>
            </p>
            <ul className="divide-y rounded-md border">
                {functions.map((fn) => (
                    <li key={fn.key} className="flex items-start gap-3 px-3 py-3">
                        <Switch
                            id={`fn-${fn.key}`}
                            className="mt-0.5"
                            checked={fn.on}
                            disabled={saving !== null}
                            onCheckedChange={(checked) => toggle(fn, checked)}
                        />
                        <div className="flex flex-col gap-1">
                            <label htmlFor={`fn-${fn.key}`} className="text-sm font-semibold">
                                {fn.label}
                            </label>
                            <span className="text-muted-foreground text-sm">{fn.description}</span>
                            <code className="text-muted-foreground text-xs">
                                {fn.method} /api/v1/{fn.path}
                            </code>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function OrganisationField({ value, onChange }: { value: Organisation | null; onChange: (o: Organisation | null) => void }) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Organisation[]>([]);

    useEffect(() => {
        if (q.trim().length < 2) {
            setResults([]);
            return;
        }
        const timer = setTimeout(async () => {
            const response = await fetch(route('admin.api.organisations', { q }), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (response.ok) setResults((await response.json()) as Organisation[]);
        }, 250);
        return () => clearTimeout(timer);
    }, [q]);

    if (value) {
        return (
            <div className="flex items-center gap-2 text-sm">
                <span>{value.label}</span>
                <Button type="button" size="sm" variant="ghost" onClick={() => onChange(null)}>
                    Retirer
                </Button>
            </div>
        );
    }

    return (
        <div className="grid gap-1">
            <Input id="key-prescriber" placeholder="Rechercher une entreprise du CRM" value={q} onChange={(e) => setQ(e.target.value)} />
            {results.length > 0 && (
                <ul className="max-h-40 overflow-y-auto rounded-md border text-sm">
                    {results.map((o) => (
                        <li key={o.id}>
                            <button
                                type="button"
                                className="hover:bg-muted w-full px-3 py-1.5 text-left"
                                onClick={() => {
                                    onChange(o);
                                    setQ('');
                                }}
                            >
                                {o.label}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function KeyDialog({ apiKey, functions, onClose }: { apiKey: ApiKeyRow | null; functions: ApiFunction[]; onClose: () => void }) {
    const [prescriber, setPrescriber] = useState<Organisation | null>(apiKey?.prescriber ?? null);
    const { data, setData, post, put, processing, errors, transform } = useForm({
        name: apiKey?.name ?? '',
        functions: apiKey?.functions ?? ([] as string[]),
        prescriber_organisation_id: apiKey?.prescriber?.id ?? (null as string | null),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ ...d, prescriber_organisation_id: prescriber?.id ?? null }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (apiKey) put(route('admin.api.keys.update', apiKey.id), options);
        else post(route('admin.api.keys.store'), options);
    };

    const tick = (key: string, checked: boolean) =>
        setData('functions', checked ? [...data.functions, key] : data.functions.filter((f) => f !== key));

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{apiKey ? `Modifier la clé « ${apiKey.name} »` : "Nouvelle clé d'accès"}</DialogTitle>
                        <DialogDescription>
                            Une clé par outil branché : elle n'ouvre que les fonctions cochées ici et allumées pour l'organisme.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="key-name">Nom de l'outil *</Label>
                        <Input
                            id="key-name"
                            maxLength={100}
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Site web"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-semibold">Fonctions ouvertes</legend>
                        {functions.map((fn) => (
                            <label key={fn.key} className="flex items-center gap-2 text-sm">
                                <Checkbox checked={data.functions.includes(fn.key)} onCheckedChange={(c) => tick(fn.key, c === true)} />
                                {fn.label}
                                {!fn.on && <span className="text-muted-foreground">(éteinte pour l'organisme)</span>}
                            </label>
                        ))}
                        <InputError message={errors.functions} />
                    </fieldset>
                    <div className="grid gap-2">
                        <Label htmlFor="key-prescriber">Commanditaire (facultatif)</Label>
                        <OrganisationField value={prescriber} onChange={setPrescriber} />
                        <p className="text-muted-foreground text-xs">Il devient le prescripteur des candidatures reçues par cette clé.</p>
                        <InputError message={errors.prescriber_organisation_id} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SecretDialog({ secret, onClose }: { secret: { name: string; secret: string }; onClose: () => void }) {
    const [copied, setCopied] = useState(false);

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Clé « {secret.name} » créée</DialogTitle>
                    <DialogDescription>Copiez cette clé maintenant : elle ne sera plus affichée.</DialogDescription>
                </DialogHeader>
                <code className="bg-muted rounded-md p-3 text-sm break-all">{secret.secret}</code>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            void navigator.clipboard.writeText(secret.secret);
                            setCopied(true);
                        }}
                    >
                        <Copy className="h-4 w-4" />
                        {copied ? 'Copiée' : 'Copier'}
                    </Button>
                    <Button type="button" onClick={onClose}>
                        J'ai copié la clé
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function RevokeDialog({ apiKey, onClose }: { apiKey: ApiKeyRow; onClose: () => void }) {
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Révoquer la clé « {apiKey.name} » ?</DialogTitle>
                    <DialogDescription>Les outils qui l'utilisent n'auront plus accès.</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Annuler
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={processing}
                        onClick={() => {
                            setProcessing(true);
                            router.delete(route('admin.api.keys.revoke', apiKey.id), { preserveScroll: true, onFinish: onClose });
                        }}
                    >
                        Révoquer
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function KeysSection({ keys, functions }: { keys: ApiKeyRow[]; functions: ApiFunction[] }) {
    const [editing, setEditing] = useState<ApiKeyRow | 'new' | null>(null);
    const [revoking, setRevoking] = useState<ApiKeyRow | null>(null);
    const labels = Object.fromEntries(functions.map((f) => [f.key, f]));

    return (
        <section aria-labelledby="api-keys" className="flex flex-col gap-3">
            <div className="flex items-center justify-between gap-4">
                <h3 id="api-keys" className="text-base font-semibold">
                    Clés d'accès
                </h3>
                <Button size="sm" onClick={() => setEditing('new')}>
                    <Plus className="h-4 w-4" />
                    Nouvelle clé
                </Button>
            </div>
            {keys.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucune clé pour l'instant.</p>
            ) : (
                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-3 py-2 font-semibold">Outil</th>
                                <th className="px-3 py-2 font-semibold">Fonctions</th>
                                <th className="px-3 py-2 font-semibold">Commanditaire</th>
                                <th className="px-3 py-2 font-semibold">Dernier appel</th>
                                <th className="px-3 py-2 font-semibold">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {keys.map((k) => (
                                <tr key={k.id} className={k.revoked_at ? 'text-muted-foreground border-t' : 'border-t'}>
                                    <td className="px-3 py-2">
                                        <span className="flex items-center gap-2 font-semibold">
                                            <KeyRound className="h-4 w-4" />
                                            {k.name}
                                        </span>
                                        <code className="text-muted-foreground text-xs">{k.prefix}…</code>
                                        <span className="text-muted-foreground block text-xs">
                                            {k.revoked_at ? `Révoquée le ${k.revoked_at}` : `Créée le ${k.created_at}`}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2">
                                        <div className="flex flex-wrap gap-1">
                                            {k.functions.length === 0 && <span className="text-muted-foreground">Aucune</span>}
                                            {k.functions.map((f) => (
                                                <Badge key={f} variant="outline">
                                                    {labels[f]?.label ?? f}
                                                    {!k.revoked_at && labels[f] && !labels[f].on && ' · éteinte pour l’organisme'}
                                                </Badge>
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-3 py-2">{k.prescriber?.label ?? <span className="text-muted-foreground">-</span>}</td>
                                    <td className="px-3 py-2">{k.last_used_at ?? <span className="text-muted-foreground">Jamais</span>}</td>
                                    <td className="px-3 py-2">
                                        {!k.revoked_at && (
                                            <div className="flex justify-end gap-2">
                                                <Button size="sm" variant="outline" onClick={() => setEditing(k)}>
                                                    <Pencil className="h-4 w-4" />
                                                    Modifier
                                                </Button>
                                                <Button size="sm" variant="outline" onClick={() => setRevoking(k)}>
                                                    <Trash2 className="h-4 w-4" />
                                                    Révoquer
                                                </Button>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {editing && <KeyDialog apiKey={editing === 'new' ? null : editing} functions={functions} onClose={() => setEditing(null)} />}
            {revoking && <RevokeDialog apiKey={revoking} onClose={() => setRevoking(null)} />}
        </section>
    );
}

function OriginSection({ originId, options }: { originId: string | null; options: Props['origin_options'] }) {
    const save = (value: string) =>
        router.put(route('admin.api.origin.update'), { origin_id: value === ALL ? null : value }, { preserveScroll: true });

    return (
        <section aria-labelledby="api-origin" className="flex max-w-xl flex-col gap-2">
            <h3 id="api-origin" className="text-base font-semibold">
                Origine des candidatures reçues
            </h3>
            <p className="text-muted-foreground text-sm">Reportée sur chaque candidature créée depuis l'API.</p>
            <Select value={originId ?? ALL} onValueChange={save}>
                <SelectTrigger aria-label="Origine des candidatures reçues">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>Aucune</SelectItem>
                    {options.map((o) => (
                        <SelectItem key={o.id} value={o.id}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </section>
    );
}

function CallsSection({ calls, keys, functions, filters }: Pick<Props, 'calls' | 'keys' | 'functions' | 'filters'>) {
    const filter = (name: keyof Props['filters'], value: string) =>
        router.get(
            route('admin.api.index'),
            { ...filters, [name]: value === ALL ? null : value },
            { preserveScroll: true, preserveState: true, replace: true },
        );

    return (
        <section aria-labelledby="api-calls" className="flex flex-col gap-3">
            <h3 id="api-calls" className="text-base font-semibold">
                Journal des appels
            </h3>
            <div className="flex flex-wrap gap-3">
                <Select value={filters.key ?? ALL} onValueChange={(v) => filter('key', v)}>
                    <SelectTrigger className="w-48" aria-label="Clé">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>Toutes les clés</SelectItem>
                        {keys.map((k) => (
                            <SelectItem key={k.id} value={k.id}>
                                {k.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select value={filters.function ?? ALL} onValueChange={(v) => filter('function', v)}>
                    <SelectTrigger className="w-64" aria-label="Fonction">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>Toutes les fonctions</SelectItem>
                        {functions.map((f) => (
                            <SelectItem key={f.key} value={f.key}>
                                {f.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select value={filters.status ?? ALL} onValueChange={(v) => filter('status', v)}>
                    <SelectTrigger className="w-44" aria-label="Résultat">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>Tous les résultats</SelectItem>
                        <SelectItem value="succes">Réussis</SelectItem>
                        <SelectItem value="erreurs">En erreur</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            {calls.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucun appel.</p>
            ) : (
                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-3 py-2 font-semibold">Date</th>
                                <th className="px-3 py-2 font-semibold">Clé</th>
                                <th className="px-3 py-2 font-semibold">Fonction</th>
                                <th className="px-3 py-2 font-semibold">Résultat</th>
                                <th className="px-3 py-2 text-right font-semibold">Éléments</th>
                                <th className="px-3 py-2 text-right font-semibold">Durée</th>
                            </tr>
                        </thead>
                        <tbody>
                            {calls.map((c) => (
                                <tr key={c.id} className="border-t">
                                    <td className="px-3 py-2 whitespace-nowrap">{c.at}</td>
                                    <td className="px-3 py-2">{c.key_name ?? <span className="text-muted-foreground">Clé refusée</span>}</td>
                                    <td className="px-3 py-2">{c.function_label ?? <code className="text-xs">{c.path}</code>}</td>
                                    <td className="px-3 py-2">
                                        <span className={c.status >= 400 ? 'text-destructive' : undefined}>{c.status}</span>
                                    </td>
                                    <td className="px-3 py-2 text-right">{c.items}</td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">{c.duration_ms} ms</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

/** Administration › API: functions switched on, access keys, origin of the candidatures received, call log. */
export default function ApiAdmin({ base_url, functions, keys, calls, filters, origin_id, origin_options, new_secret }: Props) {
    const [secret, setSecret] = useState(new_secret);
    useEffect(() => setSecret(new_secret), [new_secret]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="API" />
            <div className="flex flex-col gap-8 p-4">
                <Heading
                    title="API"
                    description="Branchez vos autres outils (site web, commanditaire, tableau de bord) sur Octopus-ERP. Chaque outil reçoit sa propre clé d'accès ; les données reçues attendent une vérification dans Candidats › Reçues par l'API."
                />
                <FunctionsSection functions={functions} baseUrl={base_url} />
                <KeysSection keys={keys} functions={functions} />
                <OriginSection originId={origin_id} options={origin_options} />
                <CallsSection calls={calls} keys={keys} functions={functions} filters={filters} />
            </div>
            {secret && <SecretDialog secret={secret} onClose={() => setSecret(null)} />}
        </AppLayout>
    );
}
