import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { pickOnEnter, SearchHint } from '@/components/sessions/search-hits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type Option } from '@/lib/crm';
import { estimateEndDate, HOURS_PER_DAY, parseHours } from '@/lib/sessions';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface Entreprise {
    id: string;
    label: string;
}

type Kind = 'intra' | 'inter' | 'individual';

interface FormProps {
    session: {
        id: string;
        number: string;
        title: string | null;
        training_id: string;
        kind: Kind;
        modality_id: string;
        organisation: Entreprise | null;
        starts_on: string;
        ends_on: string;
        planned_hours: string | null;
        location_kind: 'address' | 'company' | 'client' | 'remote';
        location_text: string | null;
        location_company_id: string | null;
        room_id: string | null;
        capacity: number | null;
        responsible_user_id: string | null;
        status: string;
        notes: string | null;
    } | null;
    defaults: {
        kind: Kind;
        organisation: Entreprise | null;
        responsible_user_id: string;
        training_id?: string | null;
        /** « Créer une session pour ce dossier »: the estimated dates and places of the dossier line (server side). */
        starts_on?: string | null;
        ends_on?: string | null;
        capacity?: number | null;
        /** The dossier the session is created for: back to its « Inscrire » dialog once saved. */
        dossier?: { id: string; line_id: string; number: string; das_id: string | null } | null;
    } | null;
    options: {
        /** modules_hours: the training has modules, the session's hours are their sum (« 10 h 30 », « à définir »). */
        training: (Option & { hours: string | null; modules_hours: string | null })[];
        kind: Option[];
        modality: Option[];
        default_modality: string | null;
        location: Option[];
        location_companies: Option[];
        /** The rooms of the organisme (« Dans nos locaux »). */
        rooms: Option[];
        /** The closures of the organisme, left out of the estimated end. */
        closures: { starts_on: string; ends_on: string; label: string }[];
        status: Option[];
        responsible: Option[];
    };
}

type SessionForm = {
    title: string;
    training_id: string;
    kind: string;
    modality_id: string;
    organisation_id: string;
    starts_on: string;
    ends_on: string;
    planned_hours: string;
    location_kind: string;
    location_text: string;
    location_company_id: string;
    room_id: string;
    capacity: string;
    responsible_user_id: string;
    status: string;
    notes: string;
    /** « Créer une session pour ce dossier »: checked again by the server. */
    from_dossier?: string;
    from_line?: string;
};

const NONE = 'none';
/** « Autre lieu » in the room choice: the place is typed. */
const OTHER_PLACE = 'other';

const KIND_LABELS: Record<string, string> = {
    intra: 'Intra (une entreprise)',
    inter: 'Inter (plusieurs entreprises ou particuliers)',
    individual: 'Individuel (un seul stagiaire)',
};

const textareaClass = 'border-input bg-background focus:ring-ring w-full rounded-md border px-3 py-2 text-sm focus:ring-2 focus:outline-hidden';

/** Stored hours (« 21.00 ») as typed (« 21 », « 17,5 »). */
function hoursInput(value: string | null | undefined): string {
    if (!value) return '';

    return value.replace('.', ',').replace(/,?0+$/, '');
}

/** Search of the entreprise of an intra session (identity only, whole organisme). */
function EntreprisePicker({ value, onPick }: { value: Entreprise | null; onPick: (e: Entreprise | null) => void }) {
    const [term, setTerm] = useState('');
    const [hits, setHits] = useState<Entreprise[]>([]);
    const [searched, setSearched] = useState(false);

    useEffect(() => {
        setSearched(false);
        if (term.trim().length < 2) {
            setHits([]);
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(`${route('sessions.organisations')}?${new URLSearchParams({ q: term })}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => (r.ok ? r.json() : null))
                .then((json) => {
                    setSearched(true);
                    setHits((json?.entreprises ?? []) as Entreprise[]);
                })
                .catch(() => undefined);
        }, 250);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [term]);

    if (value) {
        return (
            <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                <span>{value.label}</span>
                <Button type="button" variant="ghost" size="sm" onClick={() => onPick(null)}>
                    Changer
                </Button>
            </div>
        );
    }

    return (
        <div className="grid gap-1">
            <Input
                id="organisation_search"
                type="search"
                value={term}
                onChange={(e) => setTerm(e.target.value)}
                onKeyDown={(e) => pickOnEnter(e, term, hits, (h) => h.label, onPick)}
                placeholder="Nom, ville ou SIRET (2 lettres au moins)"
            />
            {hits.length > 0 && (
                <ul className="grid gap-1 rounded-md border p-1 text-sm">
                    {hits.map((h) => (
                        <li key={h.id}>
                            <button type="button" className="hover:bg-muted w-full rounded px-2 py-1 text-left" onClick={() => onPick(h)}>
                                {h.label}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <SearchHint term={term} count={hits.length} searched={searched} />
        </div>
    );
}

export default function SessionFormPage({ session, defaults, options }: FormProps) {
    const editing = session !== null;
    const [organisation, setOrganisation] = useState<Entreprise | null>(session?.organisation ?? defaults?.organisation ?? null);

    const preselected = session ? undefined : options.training.find((t) => t.value === defaults?.training_id);

    const { data, setData, post, put, processing, errors } = useForm<SessionForm>({
        title: session?.title ?? '',
        training_id: session?.training_id ?? defaults?.training_id ?? '',
        kind: session?.kind ?? defaults?.kind ?? 'inter',
        modality_id: session?.modality_id ?? options.default_modality ?? '',
        organisation_id: session?.organisation?.id ?? defaults?.organisation?.id ?? '',
        starts_on: session?.starts_on ?? defaults?.starts_on ?? '',
        ends_on: session?.ends_on ?? defaults?.ends_on ?? '',
        // A training preselected from its page: its hours, unless it has modules (their sum applies).
        planned_hours: hoursInput(session?.planned_hours ?? (preselected && !preselected.modules_hours ? preselected.hours : null)),
        location_kind: session?.location_kind ?? 'address',
        location_text: session?.location_text ?? '',
        location_company_id: session?.location_company_id ?? options.location_companies[0]?.value ?? '',
        room_id: session?.room_id ?? '',
        capacity: session?.capacity ? String(session.capacity) : defaults?.capacity ? String(defaults.capacity) : '',
        responsible_user_id: session?.responsible_user_id ?? defaults?.responsible_user_id ?? '',
        status: session?.status ?? 'planned',
        notes: session?.notes ?? '',
        ...(defaults?.dossier ? { from_dossier: defaults.dossier.id, from_line: defaults.dossier.line_id } : {}),
    });
    const forDossier = editing ? null : (defaults?.dossier ?? null);

    // In our premises: one of the rooms, or another place typed (« Autre lieu »).
    const [otherPlace, setOtherPlace] = useState(!session?.room_id && !!session?.location_text);
    const roomChoice = data.location_kind === 'company' && options.rooms.length > 0;
    const pickRoom = (value: string) => {
        setOtherPlace(value === OTHER_PLACE);
        setData((d) => ({
            ...d,
            room_id: value === NONE || value === OTHER_PLACE ? '' : value,
            location_text: value === OTHER_PLACE ? d.location_text : '',
        }));
    };

    const title = editing ? `Modifier la session ${session.number}` : 'Nouvelle session';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sessions', href: '/sessions' },
        { title: editing ? session.number : 'Nouvelle session', href: '#' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (editing) {
            put(route('sessions.update', session.id), { preserveScroll: 'errors' });
        } else {
            post(route('sessions.store'), { preserveScroll: 'errors' });
        }
    };

    const fromModules = editing ? null : (options.training.find((t) => t.value === data.training_id)?.modules_hours ?? null);
    // Hours the end date is estimated from: typed, else the modules' sum, else the training's.
    const hoursOf = (d: SessionForm) => {
        const training = options.training.find((t) => t.value === d.training_id);
        return (
            [d.planned_hours, editing ? null : training?.modules_hours, training?.hours]
                .map((h) => parseHours(h))
                .find((h) => Number.isFinite(h) && h > 0) ?? Number.NaN
        );
    };
    const sessionHours = hoursOf(data);
    const estimateOf = (d: SessionForm) => estimateEndDate(d.starts_on, hoursOf(d), options.closures) ?? d.starts_on;
    // The end follows the start, the training and the hours while it is empty or
    // still the previous estimate (7 h a working day); one changed by hand stays.
    const withEnd = (d: SessionForm, next: SessionForm): SessionForm =>
        next.starts_on !== '' && (d.ends_on === '' || d.ends_on === estimateOf(d)) ? { ...next, ends_on: estimateOf(next) } : next;

    const pickTraining = (id: string) => {
        setData((d) => {
            const picked = options.training.find((t) => t.value === id);
            // A training with modules: the hours are their sum, nothing to type.
            if (picked?.modules_hours) return withEnd(d, { ...d, training_id: id, planned_hours: '' });
            const hours = picked?.hours;
            // The hours follow the training until typed.
            const typed = d.planned_hours !== '' && d.planned_hours !== hoursInput(options.training.find((t) => t.value === d.training_id)?.hours);

            return withEnd(d, { ...d, training_id: id, planned_hours: typed ? d.planned_hours : hoursInput(hours) });
        });
    };

    const pickOrganisation = (e: Entreprise | null) => {
        setOrganisation(e);
        setData('organisation_id', e?.id ?? '');
    };

    const select = (key: keyof SessionForm, label: string, list: Option[], noneLabel: string | null = null) => (
        <div className="grid gap-2">
            <Label htmlFor={key}>{label}</Label>
            <Select value={data[key] || (noneLabel ? NONE : undefined)} onValueChange={(v) => setData(key, v === NONE ? '' : v)}>
                <SelectTrigger id={key}>
                    <SelectValue placeholder="Choisissez" />
                </SelectTrigger>
                <SelectContent>
                    {noneLabel && <SelectItem value={NONE}>{noneLabel}</SelectItem>}
                    {list.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={errors[key]} />
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <div className="flex max-w-4xl flex-col gap-6 p-4">
                <Heading title={title} />
                {forDossier && (
                    <p className="bg-muted rounded-lg p-3 text-sm">
                        Session pour le dossier {forDossier.number}, préremplie depuis sa ligne de formation. Une fois enregistrée, vous revenez au
                        dossier pour inscrire les stagiaires.
                    </p>
                )}

                <form onSubmit={submit} className="flex flex-col gap-6" noValidate>
                    <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                        <legend className="px-2 text-sm font-semibold">Formation</legend>
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="title">Intitulé (facultatif)</Label>
                            <Input
                                id="title"
                                maxLength={150}
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                placeholder="Ex. Commis de cuisine – entrée du 30 novembre 2026"
                            />
                            <p className="text-muted-foreground text-xs">
                                Affiché partout où la session apparaît ; vide : le titre de la formation et le numéro.
                            </p>
                            <InputError message={errors.title} />
                        </div>
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="training_id">Formation du catalogue *</Label>
                            <Select value={data.training_id || undefined} onValueChange={pickTraining}>
                                <SelectTrigger id="training_id">
                                    <SelectValue placeholder="Choisissez" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.training.map((o) => (
                                        <SelectItem key={o.value} value={o.value}>
                                            {o.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.training_id} />
                        </div>

                        <fieldset className="grid gap-2 md:col-span-2">
                            <legend className="mb-1 text-sm font-medium">Type *</legend>
                            <div className="flex flex-wrap gap-6">
                                {options.kind.map((k) => (
                                    <label key={k.value} className="flex items-center gap-2 text-sm">
                                        <input type="radio" name="kind" checked={data.kind === k.value} onChange={() => setData('kind', k.value)} />
                                        {KIND_LABELS[k.value] ?? k.label}
                                    </label>
                                ))}
                            </div>
                            <InputError message={errors.kind} />
                        </fieldset>

                        {data.kind !== 'inter' ? (
                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="organisation_search">{data.kind === 'intra' ? 'Entreprise *' : 'Entreprise (facultatif)'}</Label>
                                <EntreprisePicker value={organisation} onPick={pickOrganisation} />
                                <InputError message={errors.organisation_id} />
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="capacity">Nombre de places *</Label>
                                <Input
                                    id="capacity"
                                    type="number"
                                    min={1}
                                    max={1000}
                                    value={data.capacity}
                                    onChange={(e) => setData('capacity', e.target.value)}
                                />
                                <InputError message={errors.capacity} />
                            </div>
                        )}
                    </fieldset>

                    <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-3">
                        <legend className="px-2 text-sm font-semibold">Dates et lieu</legend>
                        <div className="grid gap-2">
                            <Label htmlFor="starts_on">Début *</Label>
                            <Input
                                id="starts_on"
                                type="date"
                                value={data.starts_on}
                                onChange={(e) => setData((d) => withEnd(d, { ...d, starts_on: e.target.value }))}
                            />
                            <InputError message={errors.starts_on} />
                            {!editing && Number.isFinite(sessionHours) && data.starts_on && (
                                <p className="text-muted-foreground text-xs">
                                    Fin estimée à {HOURS_PER_DAY} h par jour ouvré (jours fériés et fermetures exclus) : à ajuster.
                                </p>
                            )}
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="ends_on">Fin *</Label>
                            <Input
                                id="ends_on"
                                type="date"
                                min={data.starts_on || undefined}
                                value={data.ends_on}
                                onChange={(e) => setData('ends_on', e.target.value)}
                            />
                            <InputError message={errors.ends_on} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="planned_hours">Heures prévues</Label>
                            <Input
                                id="planned_hours"
                                inputMode="decimal"
                                value={data.planned_hours}
                                onChange={(e) => setData((d) => withEnd(d, { ...d, planned_hours: e.target.value }))}
                                placeholder="Durée de la formation"
                                disabled={editing || fromModules !== null}
                                aria-describedby="planned_hours_help"
                            />
                            <p id="planned_hours_help" className="text-muted-foreground text-xs">
                                {editing
                                    ? "Somme des modules : modifiez-les dans l'onglet Planning de la session."
                                    : fromModules !== null
                                      ? `Cette formation a des modules : les heures de la session sont leur somme (${fromModules}), modifiables ensuite dans l'onglet Planning.`
                                      : 'Formation sans module : un module unique reçoit ces heures.'}
                            </p>
                            <InputError message={errors.planned_hours} />
                        </div>
                        {select('modality_id', 'Modalité *', options.modality)}
                        {select('location_kind', 'Lieu *', options.location)}
                        {data.location_kind === 'company' && select('location_company_id', 'Société *', options.location_companies)}
                        {roomChoice && (
                            <div className="grid gap-2">
                                <Label htmlFor="room_id">Salle</Label>
                                <Select value={data.room_id || (otherPlace ? OTHER_PLACE : NONE)} onValueChange={pickRoom}>
                                    <SelectTrigger id="room_id">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>Non précisée</SelectItem>
                                        {options.rooms.map((o) => (
                                            <SelectItem key={o.value} value={o.value}>
                                                {o.label}
                                            </SelectItem>
                                        ))}
                                        <SelectItem value={OTHER_PLACE}>Autre lieu (à saisir)</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.room_id} />
                            </div>
                        )}
                        {(!roomChoice || otherPlace) && (
                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="location_text">
                                    {data.location_kind === 'address'
                                        ? 'Adresse *'
                                        : data.location_kind === 'remote'
                                          ? 'Lien ou précision'
                                          : data.location_kind === 'company'
                                            ? roomChoice
                                                ? 'Autre lieu'
                                                : 'Précision (salle…)'
                                            : 'Précision'}
                                </Label>
                                <Input
                                    id="location_text"
                                    value={data.location_text}
                                    maxLength={500}
                                    onChange={(e) => setData('location_text', e.target.value)}
                                    placeholder={
                                        data.location_kind === 'address'
                                            ? '12 rue des Écoles, 69001 Lyon'
                                            : roomChoice
                                              ? "Locaux de l'entreprise Dupont"
                                              : undefined
                                    }
                                />
                                <InputError message={errors.location_text} />
                            </div>
                        )}
                    </fieldset>

                    <fieldset className="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                        <legend className="px-2 text-sm font-semibold">Suivi</legend>
                        {select('responsible_user_id', 'Responsable', options.responsible, 'Aucun')}
                        {select('status', 'État *', options.status)}
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="notes">Notes</Label>
                            <textarea
                                id="notes"
                                rows={3}
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                className={textareaClass}
                            />
                            <InputError message={errors.notes} />
                        </div>
                    </fieldset>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Enregistrer
                        </Button>
                        <Button type="button" variant="outline" asChild>
                            <Link
                                href={
                                    editing
                                        ? route('sessions.show', session.id)
                                        : forDossier
                                          ? route('dossiers.show', forDossier.id)
                                          : route('sessions.index')
                                }
                            >
                                Annuler
                            </Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
