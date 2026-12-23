import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronDown, ChevronRight, GripVertical, MoreHorizontal, Pencil, Plus, Power, Search, Trash2 } from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

type ReferenceMeta = {
    probability?: number;
    outcome?: 'won' | 'lost' | null;
    color?: string | null;
    planning?: 'meeting' | 'call' | null;
    quote_stage?: boolean;
    force_majeure?: boolean;
    billable_cancellation?: boolean;
    reached?: boolean;
    default_for?: 'organisation' | 'person' | null;
    external_billing?: boolean;
    funding_type_id?: string | null;
    opco?: boolean;
    client?: boolean;
    prescriber?: boolean;
    partner?: 'subcontractor' | 'reseller' | null;
    region_key?: string | null;
};

/** Place of an action type in the CRM planning (meta.planning). */
const PLANNING_KINDS = { meeting: 'Rendez-vous', call: 'Appel' } as const;

/** Contractant a funding type funds by default (meta.default_for). */
const DEFAULT_FOR = { organisation: 'Entreprise contractante', person: 'Particulier contractant' } as const;

interface ReferenceItem {
    id: string;
    code: string;
    label: string;
    position: number;
    is_system: boolean;
    is_active: boolean;
    in_use: boolean;
    meta: ReferenceMeta;
}

interface ReferenceListData {
    key: string;
    label: string;
    has_probability: boolean;
    has_planning: boolean;
    has_quote_stage: boolean;
    has_force_majeure: boolean;
    has_billable_cancellation: boolean;
    has_reached: boolean;
    has_default_for: boolean;
    has_external_billing: boolean;
    has_funding_type: boolean;
    has_opco: boolean;
    has_client: boolean;
    is_region: boolean;
    has_prescriber: boolean;
    has_partner: boolean;
    group: string;
    description: string;
    items: ReferenceItem[];
}

interface ReferencesIndexProps {
    lists: Record<string, ReferenceListData>;
    status?: string;
}

interface EditorState {
    item: ReferenceItem | null; // null = creation
    label: string;
    probability: string;
    color: string; // '' = none
    planning: string; // '' = not in the planning
    quoteStage: boolean;
    forceMajeure: boolean;
    billableCancellation: boolean;
    reached: boolean;
    defaultFor: string; // '' = none
    externalBilling: boolean;
    fundingType: string; // '' = none
    opco: boolean;
    client: boolean;
    prescriber: boolean;
    partner: string; // '' = none
    regionKey: string; // '' = none
}

/** Themes of the lists, in display order; one open at a time (the one of the open list at first). */
const GROUPS = [
    'Commercial',
    'Fiches CRM',
    'Dossiers et financement',
    'Sessions et stagiaires',
    'Candidatures et admissions',
    'Facturation',
    "Marchés et appels d'offres",
    'Qualité',
    'Région',
] as const;

/** List opened from the address (?liste=), else the first one. */
const initialList = (keys: string[]): string => {
    const asked = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('liste');
    return asked && keys.includes(asked) ? asked : keys[0];
};

const fold = (text: string) =>
    text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Référentiels', href: '/admin/references' }];

export default function ReferencesIndex({ lists }: ReferencesIndexProps) {
    const keys = Object.keys(lists);
    const [current, setCurrent] = useState(() => initialList(keys));
    const [query, setQuery] = useState('');
    // One theme open at a time: opening a theme folds the other one.
    const [openGroup, setOpenGroup] = useState<string | null>(() => lists[initialList(keys)]?.group ?? null);
    const toggleGroup = (group: string) => setOpenGroup((prev) => (prev === group ? null : group));
    const list = lists[current];
    // Funding types a funding mode can give the dossier (meta.funding_type_id).
    const fundingTypes = lists.funding_type?.items ?? [];
    const fundingTypeLabel = (id: string | null | undefined) => fundingTypes.find((t) => t.id === id)?.label;
    const errors = usePage().props.errors as Record<string, string>;

    const selectList = (key: string) => {
        setCurrent(key);
        const url = new URL(window.location.href);
        url.searchParams.set('liste', key);
        window.history.replaceState(window.history.state, '', url);
    };

    // Lists of each theme matching the search (label or description).
    const grouped = useMemo(() => {
        const q = fold(query.trim());
        return GROUPS.map((group) => ({
            group,
            keys: keys.filter((key) => lists[key].group === group && (q === '' || fold(`${lists[key].label} ${lists[key].description}`).includes(q))),
        })).filter((g) => g.keys.length > 0);
    }, [keys, lists, query]);

    const [order, setOrder] = useState<ReferenceItem[]>(list.items);
    const [dragId, setDragId] = useState<string | null>(null);
    const [editor, setEditor] = useState<EditorState | null>(null);
    const [processing, setProcessing] = useState(false);

    // Server state wins whenever it changes (after a save, a reorder or a tab switch).
    useEffect(() => setOrder(list.items), [list.items]);

    const persistOrder = (next: ReferenceItem[]) => {
        setOrder(next);
        router.post(route('admin.references.reorder', current), { ids: next.map((i) => i.id) }, { preserveScroll: true, preserveState: true });
    };

    const openEditor = (item: ReferenceItem | null) =>
        setEditor({
            item,
            label: item?.label ?? '',
            probability: item?.meta.probability !== undefined ? String(item.meta.probability) : '',
            color: item?.meta.color ?? '',
            planning: item?.meta.planning ?? '',
            quoteStage: item?.meta.quote_stage === true,
            forceMajeure: item?.meta.force_majeure === true,
            billableCancellation: item?.meta.billable_cancellation === true,
            reached: item?.meta.reached === true,
            defaultFor: item?.meta.default_for ?? '',
            externalBilling: item?.meta.external_billing === true,
            fundingType: item?.meta.funding_type_id ?? '',
            opco: item?.meta.opco === true,
            client: item?.meta.client === true,
            prescriber: item?.meta.prescriber === true,
            partner: item?.meta.partner ?? '',
            regionKey: item?.meta.region_key ?? '',
        });

    const closing = editor?.item?.meta.outcome != null; // won / lost: fixed probability

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!editor) return;

        const meta: ReferenceMeta = { color: editor.color || null };
        if (list.has_probability && editor.probability !== '') meta.probability = Number(editor.probability);
        if (list.has_planning) meta.planning = editor.planning === '' ? null : (editor.planning as 'meeting' | 'call');
        if (list.has_quote_stage && !closing) meta.quote_stage = editor.quoteStage;
        if (list.has_force_majeure) meta.force_majeure = editor.forceMajeure;
        if (list.has_billable_cancellation) meta.billable_cancellation = editor.billableCancellation;
        if (list.has_reached) meta.reached = editor.reached;
        if (list.has_default_for) meta.default_for = editor.defaultFor === '' ? null : (editor.defaultFor as 'organisation' | 'person');
        if (list.has_external_billing) meta.external_billing = editor.externalBilling;
        if (list.has_opco) meta.opco = editor.opco;
        if (list.has_funding_type) meta.funding_type_id = editor.fundingType === '' ? null : editor.fundingType;
        if (list.has_client) meta.client = editor.client;
        if (list.has_prescriber) meta.prescriber = editor.prescriber;
        if (list.has_partner) meta.partner = editor.partner === '' ? null : (editor.partner as 'subcontractor' | 'reseller');
        if (list.is_region) meta.region_key = editor.regionKey.trim() === '' ? null : editor.regionKey.trim();
        const payload = { label: editor.label, meta };
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setEditor(null),
        };

        if (editor.item) {
            router.put(route('admin.references.update', [current, editor.item.id]), payload, options);
        } else {
            router.post(route('admin.references.store', current), payload, options);
        }
    };

    const toggleActive = (item: ReferenceItem) =>
        router.put(
            route('admin.references.update', [current, item.id]),
            { label: item.label, is_active: !item.is_active, meta: item.meta },
            { preserveScroll: true },
        );

    /** Settings of a value, shown in small under its label. */
    const settingsOf = (item: ReferenceItem): string[] => {
        const out: string[] = [];
        if (list.has_probability && item.meta.probability !== undefined) out.push(`${item.meta.probability} %`);
        if (list.has_quote_stage && item.meta.quote_stage) out.push('Étape du devis envoyé');
        if (list.has_planning && item.meta.planning) out.push(`Planning : ${PLANNING_KINDS[item.meta.planning]}`);
        if (list.has_force_majeure && item.meta.force_majeure) out.push('Force majeure');
        if (list.has_billable_cancellation && item.meta.billable_cancellation) out.push('Indemnité facturée');
        if (list.has_reached && item.meta.reached) out.push('Joint');
        if (list.has_default_for && item.meta.default_for) out.push(`Par défaut : ${DEFAULT_FOR[item.meta.default_for]}`);
        if (list.has_external_billing && item.meta.external_billing) out.push("Facturé hors d'Octopus-ERP");
        if (list.has_opco && item.meta.opco) out.push('OPCO de la convention');
        const funding = list.has_funding_type ? fundingTypeLabel(item.meta.funding_type_id) : undefined;
        if (funding) out.push(`Dossier : ${funding}`);
        if (list.has_client && item.meta.client) out.push('Affiche le statut commercial');
        if (list.has_prescriber && item.meta.prescriber) out.push('Prescripteur');
        if (list.has_partner && item.meta.partner) out.push(item.meta.partner === 'reseller' ? 'Partenaire revendeur' : 'Partenaire sous-traitant');
        if (list.is_region && item.meta.region_key) out.push(`Clé ${item.meta.region_key}`);
        return out;
    };

    const active = order.filter((i) => i.is_active);
    const inactive = order.filter((i) => !i.is_active);

    // Order among active values; inactive ones stay after them.
    const moveActive = (from: number, to: number) => {
        if (from === to || to < 0 || to >= active.length) return;
        const next = [...active];
        next.splice(to, 0, next.splice(from, 1)[0]);
        persistOrder([...next, ...inactive]);
    };

    const remove = (item: ReferenceItem) => {
        if (!window.confirm(`Supprimer la valeur « ${item.label} » ?`)) return;
        router.delete(route('admin.references.destroy', [current, item.id]), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Référentiels" />

            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Référentiels"
                    description="Listes de valeurs de votre organisme, utilisées dans les fiches, le pipeline et les actions"
                />

                {errors.item && (
                    <div role="alert" className="text-destructive border-destructive/30 bg-destructive/10 rounded-md border px-3 py-2 text-sm">
                        {errors.item}
                    </div>
                )}
                {errors.ids && <InputError message={errors.ids} />}

                <div className="grid gap-6 md:grid-cols-[17rem_1fr]">
                    <nav aria-label="Listes" className="flex flex-col gap-4 md:sticky md:top-4 md:self-start">
                        <div className="relative">
                            <Search className="text-muted-foreground pointer-events-none absolute top-2.5 left-2.5 h-4 w-4" aria-hidden />
                            <Input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Chercher une liste…"
                                aria-label="Chercher une liste"
                                className="pl-8"
                            />
                        </div>
                        {grouped.map(({ group, keys: groupKeys }) => {
                            const open = query.trim() !== '' || openGroup === group;
                            return (
                                <div key={group} className="flex flex-col gap-0.5">
                                    <button
                                        type="button"
                                        onClick={() => toggleGroup(group)}
                                        aria-expanded={open}
                                        className="text-muted-foreground hover:text-foreground flex items-center gap-1 px-2 py-1 text-left text-sm font-semibold"
                                    >
                                        {open ? <ChevronDown className="h-3.5 w-3.5 shrink-0" /> : <ChevronRight className="h-3.5 w-3.5 shrink-0" />}
                                        {group} ({groupKeys.length})
                                    </button>
                                    {open &&
                                        groupKeys.map((key) => (
                                            <button
                                                key={key}
                                                type="button"
                                                aria-current={key === current ? 'page' : undefined}
                                                onClick={() => selectList(key)}
                                                className={cn(
                                                    'rounded-md px-2 py-1.5 text-left text-sm transition-colors',
                                                    key === current ? 'bg-muted text-primary font-semibold' : 'text-foreground hover:bg-muted',
                                                )}
                                            >
                                                {group === 'Région' ? lists[key].label.replace(/^Région – /, '') : lists[key].label}
                                            </button>
                                        ))}
                                </div>
                            );
                        })}
                        {grouped.length === 0 && <p className="text-muted-foreground px-2 text-sm">Aucune liste ne correspond.</p>}
                    </nav>

                    <section aria-labelledby="ref-list-title" className="flex min-w-0 flex-col gap-4">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="min-w-0">
                                <p className="text-muted-foreground text-sm">{list.group}</p>
                                <h2 id="ref-list-title" className="text-xl font-semibold">
                                    {list.label}
                                </h2>
                                <p className="text-muted-foreground text-sm">{list.description}</p>
                            </div>
                            <Button onClick={() => openEditor(null)}>
                                <Plus className="h-4 w-4" />
                                Ajouter une valeur
                            </Button>
                        </div>

                        <ul className="divide-y rounded-xl border">
                            {active.map((item, index) => {
                                return (
                                    <ValueRow
                                        key={item.id}
                                        item={item}
                                        settings={settingsOf(item)}
                                        dragging={dragId === item.id}
                                        canUp={index > 0}
                                        canDown={index < active.length - 1}
                                        onDragStart={() => setDragId(item.id)}
                                        onDragEnd={() => setDragId(null)}
                                        onDrop={() => {
                                            const from = active.findIndex((i) => i.id === dragId);
                                            setDragId(null);
                                            if (from >= 0) moveActive(from, index);
                                        }}
                                        onUp={() => moveActive(index, index - 1)}
                                        onDown={() => moveActive(index, index + 1)}
                                        onEdit={() => openEditor(item)}
                                        onToggle={() => toggleActive(item)}
                                        onRemove={() => remove(item)}
                                    />
                                );
                            })}
                            {active.length === 0 && <li className="text-muted-foreground px-4 py-6 text-center text-sm">Aucune valeur active.</li>}
                        </ul>
                        <p className="text-muted-foreground text-xs">Glissez-déposez les lignes pour changer l'ordre d'affichage dans les listes.</p>

                        {inactive.length > 0 && (
                            <div className="flex flex-col gap-2">
                                <h3 className="text-muted-foreground text-sm font-semibold">Inactives ({inactive.length})</h3>
                                <p className="text-muted-foreground text-xs">
                                    Plus proposées dans les listes ; gardées sur les fiches qui les utilisent.
                                </p>
                                <ul className="divide-y rounded-xl border">
                                    {inactive.map((item) => (
                                        <ValueRow
                                            key={item.id}
                                            item={item}
                                            settings={settingsOf(item)}
                                            onEdit={() => openEditor(item)}
                                            onToggle={() => toggleActive(item)}
                                            onRemove={() => remove(item)}
                                        />
                                    ))}
                                </ul>
                            </div>
                        )}
                    </section>
                </div>
            </div>

            <Dialog open={editor !== null} onOpenChange={(open) => !open && setEditor(null)}>
                <DialogContent>
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <DialogHeader>
                            <DialogTitle>{editor?.item ? 'Modifier la valeur' : 'Ajouter une valeur'}</DialogTitle>
                            <DialogDescription>{list.label}</DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="ref-label">Libellé</Label>
                            <Input
                                id="ref-label"
                                value={editor?.label ?? ''}
                                onChange={(e) => setEditor((s) => s && { ...s, label: e.target.value })}
                                required
                                autoFocus
                            />
                            <InputError message={errors.label} />
                        </div>

                        {list.has_probability && (
                            <div className="grid gap-2">
                                <Label htmlFor="ref-probability">Probabilité de gain (%)</Label>
                                <Input
                                    id="ref-probability"
                                    type="number"
                                    min={0}
                                    max={100}
                                    step={1}
                                    value={editor?.probability ?? ''}
                                    onChange={(e) => setEditor((s) => s && { ...s, probability: e.target.value })}
                                    disabled={closing}
                                    required={!closing}
                                />
                                {closing && <p className="text-muted-foreground text-xs">Étape de clôture : probabilité fixe.</p>}
                                <InputError message={errors['meta.probability']} />
                            </div>
                        )}

                        {list.has_planning && (
                            <div className="grid gap-2">
                                <Label htmlFor="ref-planning">Planning commercial</Label>
                                <select
                                    id="ref-planning"
                                    className="border-input bg-background focus:ring-ring h-9 w-full rounded-md border px-3 text-sm focus:ring-2 focus:outline-hidden"
                                    value={editor?.planning ?? ''}
                                    onChange={(e) => setEditor((s) => s && { ...s, planning: e.target.value })}
                                >
                                    <option value="">Non affiché</option>
                                    <option value="meeting">Rendez-vous (planning et compte rendu de RDV)</option>
                                    <option value="call">Appel (planning, s'il a une échéance)</option>
                                </select>
                                <InputError message={errors['meta.planning']} />
                            </div>
                        )}

                        {list.has_quote_stage && !closing && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.quoteStage ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, quoteStage: e.target.checked })}
                                    />
                                    Étape d'un devis envoyé
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    À l'envoi d'un devis, l'opportunité passe à cette étape si elle n'y est pas encore. Une seule étape : la cocher la
                                    retire des autres.
                                </p>
                                <InputError message={errors['meta.quote_stage']} />
                            </div>
                        )}

                        {list.has_reached && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.reached ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, reached: e.target.checked })}
                                    />
                                    Compte comme joint
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    Un appel fait avec ce résultat compte dans le taux de réponse des tableaux de bord.
                                </p>
                                <InputError message={errors['meta.reached']} />
                            </div>
                        )}

                        {list.has_force_majeure && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.forceMajeure ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, forceMajeure: e.target.checked })}
                                    />
                                    Force majeure
                                </label>
                                <p className="text-muted-foreground text-xs">Un abandon pour ce motif n'entraîne jamais de dédit.</p>
                                <InputError message={errors['meta.force_majeure']} />
                            </div>
                        )}

                        {list.has_billable_cancellation && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.billableCancellation ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, billableCancellation: e.target.checked })}
                                    />
                                    Annulation imputable au commanditaire : facturer l'indemnité
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    Une session d'un lot « Session (forfait) » annulée pour ce motif, avant toute heure réalisée, facture l'indemnité
                                    d'annulation du lot.
                                </p>
                                <InputError message={errors['meta.billable_cancellation']} />
                            </div>
                        )}

                        {list.has_default_for && (
                            <div className="grid gap-1">
                                <Label htmlFor="ref-default-for">Financement initial d'un dossier</Label>
                                <select
                                    id="ref-default-for"
                                    className="border-input bg-background focus:ring-ring h-9 w-full rounded-md border px-3 text-sm focus:ring-2 focus:outline-hidden"
                                    value={editor?.defaultFor ?? ''}
                                    onChange={(e) => setEditor((s) => s && { ...s, defaultFor: e.target.value })}
                                >
                                    <option value="">Jamais par défaut</option>
                                    <option value="organisation">Par défaut quand le contractant est une entreprise</option>
                                    <option value="person">Par défaut quand le contractant est un particulier</option>
                                </select>
                                <p className="text-muted-foreground text-xs">
                                    Un dossier créé depuis un devis accepté reçoit un financement de ce type pour tout son prix, quand le mode de
                                    financement du devis ne désigne aucun type. Une seule valeur par cas ; aucune : pas de financement initial.
                                </p>
                                <InputError message={errors['meta.default_for']} />
                            </div>
                        )}

                        {list.has_funding_type && (
                            <div className="grid gap-1">
                                <label htmlFor="reference_funding_type" className="text-sm font-medium">
                                    Financement du dossier
                                </label>
                                <select
                                    id="reference_funding_type"
                                    className="border-input bg-background focus:ring-ring h-9 w-full rounded-md border px-3 text-sm focus:ring-2 focus:outline-hidden"
                                    value={editor?.fundingType ?? ''}
                                    onChange={(e) => setEditor((s) => s && { ...s, fundingType: e.target.value })}
                                >
                                    <option value="">Aucun : le type par défaut du contractant</option>
                                    {fundingTypes
                                        .filter((t) => t.is_active || t.id === editor?.fundingType)
                                        .map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.label}
                                            </option>
                                        ))}
                                </select>
                                <p className="text-muted-foreground text-xs">
                                    Le dossier créé depuis un devis de ce mode commence avec un financement de ce type (Types de financeur), « À
                                    demander », pour tout son prix.
                                </p>
                                <InputError message={errors['meta.funding_type_id']} />
                            </div>
                        )}

                        {list.has_client && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.client ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, client: e.target.checked })}
                                    />
                                    Rôle client : affiche le statut commercial
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    Une entreprise avec ce rôle (ou sans rôle) montre son statut prospect, client ou inactif ; un OPCO ou un
                                    sous-traitant ne le montre pas.
                                </p>
                                <InputError message={errors['meta.client']} />
                            </div>
                        )}

                        {list.has_prescriber && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.prescriber ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, prescriber: e.target.checked })}
                                    />
                                    Prescripteur : oriente des stagiaires
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    Une organisation de ce type reçoit son code prescripteur Région (fichier d'import des stagiaires).
                                </p>
                                <InputError message={errors['meta.prescriber']} />
                            </div>
                        )}

                        {list.has_partner && (
                            <div className="grid gap-1">
                                <Label htmlFor="ref-partner">Partenaire</Label>
                                <select
                                    id="ref-partner"
                                    className="border-input bg-background focus:ring-ring h-9 w-full rounded-md border px-3 text-sm focus:ring-2 focus:outline-hidden"
                                    value={editor?.partner ?? ''}
                                    onChange={(e) => setEditor((s) => s && { ...s, partner: e.target.value })}
                                >
                                    <option value="">Pas un partenaire</option>
                                    <option value="subcontractor">Sous-traitant : réalise des formations vendues par l'organisme</option>
                                    <option value="reseller">Revendeur : vend les formations de l'organisme</option>
                                </select>
                                <p className="text-muted-foreground text-xs">
                                    Une entreprise de ce type est proposée dans CRM › Partenaires (formations partenaires et mouvements).
                                </p>
                                <InputError message={errors['meta.partner']} />
                            </div>
                        )}

                        {list.is_region && (
                            <div className="grid gap-1">
                                <label htmlFor="region-key" className="text-sm font-medium">
                                    Clé Région
                                </label>
                                <Input
                                    id="region-key"
                                    value={editor?.regionKey ?? ''}
                                    maxLength={10}
                                    onChange={(e) => setEditor((s) => s && { ...s, regionKey: e.target.value })}
                                />
                                <p className="text-muted-foreground text-xs">
                                    Code de cette valeur dans le fichier d'import de la plateforme Région.
                                </p>
                                <InputError message={errors['meta.region_key']} />
                            </div>
                        )}

                        {list.has_opco && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.opco ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, opco: e.target.checked })}
                                    />
                                    Payé par l'OPCO de la convention collective
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    Le dossier créé depuis un devis donne ce financement à l'OPCO de la convention collective (IDCC) de l'entreprise
                                    contractante, quand sa fiche existe ; sinon à l'entreprise.
                                </p>
                                <InputError message={errors['meta.opco']} />
                            </div>
                        )}

                        {list.has_external_billing && (
                            <div className="grid gap-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={editor?.externalBilling ?? false}
                                        onChange={(e) => setEditor((s) => s && { ...s, externalBilling: e.target.checked })}
                                    />
                                    Facturé hors d'Octopus-ERP (ex. CPF)
                                </label>
                                <p className="text-muted-foreground text-xs">
                                    La part d'un financement de ce type est retirée de la facture du contractant ; Octopus-ERP n'émet aucune facture
                                    pour elle.
                                </p>
                                <InputError message={errors['meta.external_billing']} />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="ref-color">Couleur (facultative)</Label>
                            <div className="flex items-center gap-3">
                                <Input
                                    id="ref-color"
                                    type="color"
                                    className="h-9 w-16 p-1"
                                    value={editor?.color || '#6b7280'}
                                    onChange={(e) => setEditor((s) => s && { ...s, color: e.target.value })}
                                />
                                {editor?.color && (
                                    <Button type="button" variant="ghost" size="sm" onClick={() => setEditor((s) => s && { ...s, color: '' })}>
                                        Retirer la couleur
                                    </Button>
                                )}
                            </div>
                            <InputError message={errors['meta.color']} />
                        </div>

                        {editor?.item && <p className="text-muted-foreground text-xs">Code : {editor.item.code} (non modifiable)</p>}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setEditor(null)}>
                                Annuler
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Enregistrer
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

interface ValueRowProps {
    item: ReferenceItem;
    settings: string[];
    dragging?: boolean;
    canUp?: boolean;
    canDown?: boolean;
    onDragStart?: () => void;
    onDragEnd?: () => void;
    onDrop?: () => void;
    onUp?: () => void;
    onDown?: () => void;
    onEdit: () => void;
    onToggle: () => void;
    onRemove: () => void;
}

/** One value: label in large, its settings in small below, actions in a menu. Drag only for active values. */
function ValueRow({
    item,
    settings,
    dragging,
    canUp,
    canDown,
    onDragStart,
    onDragEnd,
    onDrop,
    onUp,
    onDown,
    onEdit,
    onToggle,
    onRemove,
}: ValueRowProps) {
    const draggable = onDragStart !== undefined;
    const notes = [...settings, ...(item.is_system ? ['Valeur système'] : []), ...(item.in_use ? ['Utilisée'] : [])];
    return (
        <li
            draggable={draggable}
            onDragStart={onDragStart}
            onDragEnd={onDragEnd}
            onDragOver={draggable ? (e) => e.preventDefault() : undefined}
            onDrop={
                draggable
                    ? (e) => {
                          e.preventDefault();
                          onDrop?.();
                      }
                    : undefined
            }
            className={cn('flex items-center gap-3 px-3 py-2.5', dragging && 'opacity-40', !item.is_active && 'bg-muted/40')}
        >
            {draggable ? (
                <GripVertical className="text-muted-foreground h-4 w-4 shrink-0 cursor-grab" aria-hidden />
            ) : (
                <span className="w-4 shrink-0" aria-hidden />
            )}
            {item.meta.color && <span className="h-3 w-3 shrink-0 rounded-full border" style={{ backgroundColor: item.meta.color }} aria-hidden />}
            <div className="min-w-0 flex-1">
                <p className={cn(!item.is_active && 'text-muted-foreground')}>{item.label}</p>
                {notes.length > 0 && <p className="text-muted-foreground text-xs">{notes.join(' · ')}</p>}
            </div>
            <Button variant="ghost" size="icon" onClick={onEdit} aria-label={`Modifier ${item.label}`}>
                <Pencil className="h-4 w-4" />
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon" aria-label={`Autres actions pour ${item.label}`}>
                        <MoreHorizontal className="h-4 w-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {onUp && (
                        <DropdownMenuItem onSelect={onUp} disabled={!canUp}>
                            <ArrowUp className="h-4 w-4" />
                            Monter
                        </DropdownMenuItem>
                    )}
                    {onDown && (
                        <DropdownMenuItem onSelect={onDown} disabled={!canDown}>
                            <ArrowDown className="h-4 w-4" />
                            Descendre
                        </DropdownMenuItem>
                    )}
                    {(onUp || onDown) && <DropdownMenuSeparator />}
                    <DropdownMenuItem onSelect={onToggle} disabled={item.is_system && item.is_active}>
                        <Power className="h-4 w-4" />
                        {item.is_active ? 'Désactiver' : 'Réactiver'}
                        {item.is_system && item.is_active && <span className="text-muted-foreground ml-auto text-xs">système</span>}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        onSelect={onRemove}
                        disabled={item.is_system || item.in_use}
                        className="text-destructive focus:text-destructive"
                    >
                        <Trash2 className="h-4 w-4" />
                        Supprimer
                        {(item.is_system || item.in_use) && (
                            <span className="text-muted-foreground ml-auto text-xs">{item.is_system ? 'système' : 'utilisée : désactivez-la'}</span>
                        )}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </li>
    );
}
