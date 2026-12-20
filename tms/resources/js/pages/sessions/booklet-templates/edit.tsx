import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

// Types, not interfaces: useForm needs their implicit index signature.
type Member = {
    role: string;
    name: string;
    phone: string | null;
    email: string | null;
};

type Part = {
    id: string;
    type: string;
    title: string;
    enabled: boolean;
    body?: string;
    file?: string;
    size?: number;
    signers?: string[];
};

interface Template {
    id: string | null;
    name: string;
    cover_title: string | null;
    director_note: string | null;
    team: Member[];
    parts: Part[];
    logos: string[];
    is_default: boolean;
    archived: boolean;
    training_ids: string[];
}

interface Props {
    template: Template;
    training_options: { id: string; title: string }[];
    filled_parts: Record<string, string>;
    fields: Record<string, string>;
}

const textareaClass = 'border-input bg-background focus:ring-ring w-full rounded-md border px-3 py-2 text-sm focus:ring-2 focus:outline-hidden';

const KINDS: Record<string, string> = { text: 'Texte', pdf: 'PDF inséré', commitment: 'Engagement à signer' };

const SIGNERS = [
    { value: 'trainee', label: "L'apprenti" },
    { value: 'legal', label: 'Le représentant légal (mineur)' },
    { value: 'tutor', label: "Le maître d'apprentissage" },
    { value: 'employer', label: "L'entreprise" },
];

// A part typed here gets its real id from the server at the next save.
let drafts = 0;
const draftId = () => `nouveau-${++drafts}`;

export default function BookletTemplateEdit({ template, training_options, filled_parts, fields }: Props) {
    const { data, setData, post, put, processing, errors, isDirty, setDefaults } = useForm({
        name: template.name,
        cover_title: template.cover_title ?? '',
        director_note: template.director_note ?? '',
        team: template.team.map((m) => ({ ...m, phone: m.phone ?? '', email: m.email ?? '' })),
        parts: template.parts,
        training_ids: template.training_ids,
    });
    const err = errors as Record<string, string | undefined>;
    const [trainingQuery, setTrainingQuery] = useState('');
    const [pdf, setPdf] = useState<{ title: string; file: File | null; errors: Record<string, string> }>({ title: '', file: null, errors: {} });
    const [logoError, setLogoError] = useState<string>();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Modèles de livret', href: '/livrets/modeles' },
        { title: template.name || 'Nouveau modèle', href: '#' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (template.id === null) {
            post(route('sessions.booklet-templates.store'));
            return;
        }
        put(route('sessions.booklet-templates.update', template.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const parts = (page.props as unknown as Props).template.parts;
                setData('parts', parts);
                setDefaults({ ...data, parts });
            },
        });
    };

    const setPart = (i: number, change: Partial<Part>) =>
        setData(
            'parts',
            data.parts.map((p, j) => (j === i ? { ...p, ...change } : p)),
        );
    const movePart = (i: number, by: -1 | 1) => {
        const parts = [...data.parts];
        [parts[i], parts[i + by]] = [parts[i + by], parts[i]];
        setData('parts', parts);
    };
    const addPart = (type: string, title = '') =>
        setData('parts', [
            ...data.parts,
            {
                id: draftId(),
                type,
                title,
                enabled: true,
                ...(KINDS[type] ? { body: '', signers: type === 'commitment' ? ['trainee'] : [] } : {}),
            },
        ]);
    const toggleSigner = (i: number, signer: string, on: boolean) => {
        const signers = data.parts[i].signers ?? [];
        setPart(i, { signers: on ? [...signers, signer] : signers.filter((s) => s !== signer) });
    };

    const setMember = (i: number, key: keyof Member, value: string) =>
        setData(
            'team',
            data.team.map((m, j) => (j === i ? { ...m, [key]: value } : m)),
        );

    // The server adds the document to the saved template; what is being typed here is kept.
    const addPdf = () => {
        const known = template.parts.map((p) => p.id);
        router.post(
            route('sessions.booklet-templates.files.store', template.id!),
            { title: pdf.title, file: pdf.file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (e) => setPdf((p) => ({ ...p, errors: e })),
                onSuccess: (page) => {
                    const saved = (page.props as unknown as Props).template.parts;
                    setData((d) => {
                        const parts = [...d.parts];
                        saved.forEach((p, i) => {
                            if (known.includes(p.id)) return;
                            const before = parts.findIndex((x) => x.id === saved[i - 1]?.id);
                            parts.splice(before === -1 ? parts.length : before + 1, 0, p);
                        });
                        return { ...d, parts };
                    });
                    setPdf({ title: '', file: null, errors: {} });
                },
            },
        );
    };
    const addLogo = (file: File | undefined) => {
        if (!file) return;
        router.post(
            route('sessions.booklet-templates.logos.store', template.id!),
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (e) => setLogoError(e.logo),
                onSuccess: () => setLogoError(undefined),
            },
        );
    };

    const missing = Object.entries(filled_parts).filter(([type]) => !data.parts.some((p) => p.type === type));
    const trainings = training_options.filter((t) => t.title.toLowerCase().includes(trainingQuery.trim().toLowerCase()));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={template.name || 'Nouveau modèle de livret'} />
            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={template.name || 'Nouveau modèle de livret'}
                        description="Les informations de l'apprenti, de l'entreprise et du contrat s'ajoutent seules dans chaque livret."
                    />
                    {template.id !== null && (
                        <Button asChild variant="outline">
                            <a href={route('sessions.booklet-templates.preview', template.id)} target="_blank" rel="noreferrer">
                                Aperçu PDF
                            </a>
                        </Button>
                    )}
                </div>

                <form onSubmit={submit} className="grid gap-6">
                    <section className="grid gap-4 rounded-lg border p-4">
                        <h2 className="text-xl font-semibold">Présentation</h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1">
                                <Label htmlFor="name">Nom du modèle</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Commis de cuisine"
                                />
                                <InputError message={err.name} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="cover_title">Titre de la page de garde</Label>
                                <Input
                                    id="cover_title"
                                    value={data.cover_title}
                                    onChange={(e) => setData('cover_title', e.target.value)}
                                    placeholder="Livret d'apprentissage"
                                />
                                <InputError message={err.cover_title} />
                            </div>
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="director_note">Mot de la direction</Label>
                            <textarea
                                id="director_note"
                                rows={3}
                                className={textareaClass}
                                value={data.director_note}
                                onChange={(e) => setData('director_note', e.target.value)}
                            />
                            <InputError message={err.director_note} />
                        </div>
                        {template.id !== null && (
                            <div className="grid gap-2">
                                <Label htmlFor="logo">Logos des partenaires (PNG ou JPEG, 5 au plus)</Label>
                                <div className="flex flex-wrap items-center gap-3">
                                    {template.logos.map((file) => (
                                        <div key={file} className="flex items-center gap-1 rounded-md border p-2">
                                            <img
                                                src={route('sessions.booklet-templates.logos.show', [template.id, file])}
                                                alt="Logo"
                                                className="h-8 w-auto"
                                            />
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Retirer le logo"
                                                onClick={() =>
                                                    router.delete(route('sessions.booklet-templates.logos.destroy', [template.id, file]), {
                                                        preserveScroll: true,
                                                        preserveState: true,
                                                    })
                                                }
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    ))}
                                    <Input
                                        id="logo"
                                        type="file"
                                        accept="image/png,image/jpeg"
                                        className="max-w-xs"
                                        onChange={(e) => {
                                            addLogo(e.target.files?.[0]);
                                            e.target.value = '';
                                        }}
                                    />
                                </div>
                                <InputError message={logoError} />
                            </div>
                        )}
                    </section>

                    {template.is_default ? (
                        <p className="text-muted-foreground text-sm">Ce modèle par défaut sert à toutes les formations qui n'ont pas le leur.</p>
                    ) : (
                        <section className="grid gap-3 rounded-lg border p-4">
                            <h2 className="text-xl font-semibold">Formations</h2>
                            <p className="text-muted-foreground text-sm">
                                Une formation n'a qu'un modèle : la cocher ici la retire de son modèle précédent.
                            </p>
                            <Input
                                aria-label="Rechercher une formation"
                                placeholder="Rechercher une formation…"
                                value={trainingQuery}
                                onChange={(e) => setTrainingQuery(e.target.value)}
                            />
                            <div className="grid max-h-64 gap-2 overflow-y-auto">
                                {trainings.map((t) => (
                                    <label key={t.id} className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={data.training_ids.includes(t.id)}
                                            onCheckedChange={(on) =>
                                                setData(
                                                    'training_ids',
                                                    on === true ? [...data.training_ids, t.id] : data.training_ids.filter((id) => id !== t.id),
                                                )
                                            }
                                        />
                                        {t.title}
                                    </label>
                                ))}
                                {trainings.length === 0 && <p className="text-muted-foreground text-sm">Aucune formation trouvée.</p>}
                            </div>
                            <InputError message={err.training_ids} />
                        </section>
                    )}

                    <section className="grid gap-3 rounded-lg border p-4">
                        <h2 className="text-xl font-semibold">Contenu du livret</h2>
                        <p className="text-muted-foreground text-sm">
                            Les parties s'impriment dans cet ordre, après la page de garde. Une partie masquée reste ici mais n'apparaît pas dans le
                            livret.
                        </p>
                        <ol className="grid gap-2">
                            {data.parts.map((p, i) => (
                                <li key={p.id} className="grid gap-3 rounded-md border p-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Monter « ${p.title} »`}
                                            disabled={i === 0}
                                            onClick={() => movePart(i, -1)}
                                        >
                                            <ArrowUp className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Descendre « ${p.title} »`}
                                            disabled={i === data.parts.length - 1}
                                            onClick={() => movePart(i, 1)}
                                        >
                                            <ArrowDown className="h-4 w-4" />
                                        </Button>
                                        <Input
                                            aria-label="Titre de la partie"
                                            className="min-w-48 flex-1"
                                            value={p.title}
                                            onChange={(e) => setPart(i, { title: e.target.value })}
                                        />
                                        <span className="text-muted-foreground text-xs">{KINDS[p.type] ?? 'Remplie par Octopus'}</span>
                                        <label className="flex items-center gap-2 text-sm">
                                            <Switch checked={p.enabled} onCheckedChange={(on) => setPart(i, { enabled: on })} />
                                            {p.enabled ? 'Affichée' : 'Masquée'}
                                        </label>
                                        {KINDS[p.type] && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Retirer « ${p.title} »`}
                                                onClick={() =>
                                                    setData(
                                                        'parts',
                                                        data.parts.filter((_, j) => j !== i),
                                                    )
                                                }
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        )}
                                    </div>
                                    {['type', 'title', 'file'].map((k) => (
                                        <InputError key={k} message={err[`parts.${i}.${k}`]} />
                                    ))}
                                    {p.type === 'pdf' && template.id !== null && p.file && (
                                        <a
                                            href={route('sessions.booklet-templates.files.show', [template.id, p.file])}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-primary text-sm hover:underline"
                                        >
                                            Ouvrir le document ({Math.ceil((p.size ?? 0) / 1024)} Ko)
                                        </a>
                                    )}
                                    {p.body !== undefined && (
                                        <div className="grid gap-1">
                                            <textarea
                                                aria-label={`Texte de « ${p.title} »`}
                                                rows={6}
                                                className={textareaClass}
                                                value={p.body}
                                                onChange={(e) => setPart(i, { body: e.target.value })}
                                            />
                                            <InputError message={err[`parts.${i}.body`]} />
                                        </div>
                                    )}
                                    {KINDS[p.type] && (
                                        <fieldset className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                            <legend className="text-muted-foreground mb-1 text-xs">À approuver à l'ouverture du livret par</legend>
                                            {SIGNERS.map((s) => (
                                                <label key={s.value} className="flex items-center gap-2">
                                                    <Checkbox
                                                        checked={(p.signers ?? []).includes(s.value)}
                                                        onCheckedChange={(on) => toggleSigner(i, s.value, on === true)}
                                                    />
                                                    {s.label}
                                                </label>
                                            ))}
                                            <InputError message={err[`parts.${i}.signers`]} />
                                        </fieldset>
                                    )}
                                </li>
                            ))}
                        </ol>
                        <InputError message={err.parts} />
                        <div className="flex flex-wrap gap-2">
                            <Button type="button" variant="outline" size="sm" onClick={() => addPart('text')}>
                                <Plus className="h-4 w-4" /> Texte
                            </Button>
                            <Button type="button" variant="outline" size="sm" onClick={() => addPart('commitment')}>
                                <Plus className="h-4 w-4" /> Engagement à signer
                            </Button>
                            {missing.map(([type, title]) => (
                                <Button key={type} type="button" variant="outline" size="sm" onClick={() => addPart(type, title)}>
                                    <Plus className="h-4 w-4" /> {title}
                                </Button>
                            ))}
                        </div>
                        <details className="text-sm">
                            <summary className="text-primary cursor-pointer">Mise en forme et champs automatiques</summary>
                            <p className="mt-2">
                                « # » en début de ligne : un titre. « - » : une liste. Une ligne vide : un nouveau paragraphe. Les champs sont
                                remplacés dans chaque livret :
                            </p>
                            <ul className="text-muted-foreground mt-1 grid gap-1 sm:grid-cols-2">
                                {Object.entries(fields).map(([k, label]) => (
                                    <li key={k}>
                                        <code>{`{${k}}`}</code> : {label}
                                    </li>
                                ))}
                            </ul>
                        </details>
                        {template.id === null ? (
                            <p className="text-muted-foreground text-sm">Enregistrez le modèle pour y ajouter des PDF et des logos.</p>
                        ) : (
                            <div className="grid gap-2 border-t pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                                <div className="grid gap-1">
                                    <Label htmlFor="pdf_title">Ajouter un PDF : titre</Label>
                                    <Input
                                        id="pdf_title"
                                        value={pdf.title}
                                        onChange={(e) => setPdf({ ...pdf, title: e.target.value })}
                                        placeholder="Règlement intérieur"
                                    />
                                    <InputError message={pdf.errors.title} />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="pdf_file">Fichier PDF (20 Mo au plus)</Label>
                                    <Input
                                        id="pdf_file"
                                        type="file"
                                        accept="application/pdf"
                                        onChange={(e) => setPdf({ ...pdf, file: e.target.files?.[0] ?? null })}
                                    />
                                    <InputError message={pdf.errors.file} />
                                </div>
                                <Button type="button" variant="outline" onClick={addPdf}>
                                    Ajouter le PDF
                                </Button>
                            </div>
                        )}
                    </section>

                    <section className="grid gap-3 rounded-lg border p-4">
                        <h2 className="text-xl font-semibold">Équipe du centre de formation</h2>
                        <p className="text-muted-foreground text-sm">
                            Responsable de formation, référent handicap, référent mobilité… Les formateurs des séances s'ajoutent seuls.
                        </p>
                        {data.team.map((m, i) => (
                            <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1fr_9rem_1fr_auto]">
                                {(
                                    [
                                        ['role', 'Rôle'],
                                        ['name', 'Prénom NOM'],
                                        ['phone', 'Téléphone'],
                                        ['email', 'E-mail'],
                                    ] as const
                                ).map(([key, label]) => (
                                    <div key={key}>
                                        <Input
                                            aria-label={label}
                                            placeholder={label}
                                            value={m[key] ?? ''}
                                            onChange={(e) => setMember(i, key, e.target.value)}
                                        />
                                        <InputError message={err[`team.${i}.${key}`]} />
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Retirer la ligne"
                                    onClick={() =>
                                        setData(
                                            'team',
                                            data.team.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            </div>
                        ))}
                        <InputError message={err.team} />
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setData('team', [...data.team, { role: '', name: '', phone: '', email: '' }])}
                            >
                                <Plus className="h-4 w-4" /> Ajouter une personne
                            </Button>
                        </div>
                    </section>

                    <div className="bg-background sticky bottom-0 flex items-center gap-3 border-t py-3">
                        <Button type="submit" disabled={processing}>
                            Enregistrer
                        </Button>
                        {isDirty && <span className="text-muted-foreground text-sm">Modifications non enregistrées (absentes de l'aperçu).</span>}
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
