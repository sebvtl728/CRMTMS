import { ORGANISATION_SEARCH_URL } from '@/components/marches/group-members';
import { Choice, Field, LongText, type Option } from '@/components/qualite/register-fields';
import { FichePicker, type Picked } from '@/components/sessions/fiche-picker';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Link, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';

interface TenderFields {
    id: string;
    consultation_ref: string | null;
    subject: string | null;
    platform_url: string | null;
    deadline_input: string | null;
    deadline_label: string | null;
    answer_expected_on: string | null;
    own_role_id: string | null;
    own_role: string | null;
}

interface Lot {
    id: string;
    number: string;
    title: string;
    amount: string | null;
    amount_label: string | null;
    result_id: string | null;
    result: string | null;
}

interface Member {
    id: string;
    organisation_id: string;
    label: string;
    role_id: string;
    role: string | null;
    share: string | null;
}

interface Document {
    id: string;
    label: string;
    provided: boolean;
    comment: string | null;
    original_name: string | null;
    download_url: string | null;
}

interface Props {
    tender: TenderFields;
    lots: Lot[];
    members: Member[];
    documents: Document[];
    can_edit: boolean;
    commitment: { title: string; url: string | null } | null;
    create_commitment_url: string | null;
    base_url: string;
    options: { roles: Option[]; results: Option[] };
}

const keep = { preserveScroll: true };

/** « Appel d'offres » on the page of its opportunity (Marchés M3). */
export function TenderBlock(props: Props) {
    const { tender, can_edit, commitment, create_commitment_url } = props;
    const [editing, setEditing] = useState(false);

    return (
        <div className="grid gap-5 text-sm">
            {(commitment || create_commitment_url) && (
                <div className="bg-muted flex flex-wrap items-center justify-between gap-2 rounded-lg p-3">
                    {commitment ? (
                        <span>
                            <span className="text-muted-foreground">Engagement : </span>
                            {commitment.url ? (
                                <Link href={commitment.url} className="text-primary font-semibold hover:underline">
                                    {commitment.title}
                                </Link>
                            ) : (
                                <span>{commitment.title}</span>
                            )}
                        </span>
                    ) : (
                        <>
                            <span>Appel d’offres gagné : créez l’engagement pour suivre ses lots, places et commandes.</span>
                            <Button asChild size="sm">
                                <Link href={create_commitment_url!}>Créer l’engagement</Link>
                            </Button>
                        </>
                    )}
                </div>
            )}

            {editing ? (
                <TenderForm {...props} onDone={() => setEditing(false)} />
            ) : (
                <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-3">
                    <Item label="Consultation" value={tender.consultation_ref} />
                    <Item label="Date limite de dépôt" value={tender.deadline_label} />
                    <Item
                        label="Réponse attendue le"
                        value={tender.answer_expected_on ? new Date(tender.answer_expected_on).toLocaleDateString('fr-FR') : null}
                    />
                    <Item label="Rôle de l’organisme" value={tender.own_role} />
                    <div className="sm:col-span-2">
                        <dt className="text-muted-foreground">Plateforme</dt>
                        <dd>
                            {tender.platform_url ? (
                                <a
                                    href={tender.platform_url}
                                    target="_blank"
                                    rel="noreferrer noopener"
                                    className="text-primary break-all hover:underline"
                                >
                                    {tender.platform_url}
                                </a>
                            ) : (
                                '-'
                            )}
                        </dd>
                    </div>
                    {tender.subject && <p className="whitespace-pre-line sm:col-span-3">{tender.subject}</p>}
                    {can_edit && (
                        <div className="sm:col-span-3">
                            <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                                Modifier
                            </Button>
                        </div>
                    )}
                </dl>
            )}

            <Lots {...props} />
            <Members {...props} />
            <Documents {...props} />
        </div>
    );
}

function Item({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd>{value ?? '-'}</dd>
        </div>
    );
}

function TenderForm({ tender, base_url, options, onDone }: Props & { onDone: () => void }) {
    const form = useForm({
        consultation_ref: tender.consultation_ref ?? '',
        subject: tender.subject ?? '',
        platform_url: tender.platform_url ?? '',
        deadline_at: tender.deadline_input ?? '',
        answer_expected_on: tender.answer_expected_on ?? '',
        own_role_id: tender.own_role_id ?? '',
    });

    return (
        <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    id="consultation_ref"
                    label="Référence de la consultation"
                    value={form.data.consultation_ref}
                    maxLength={100}
                    onChange={(v) => form.setData('consultation_ref', v)}
                    error={form.errors.consultation_ref}
                />
                <Field
                    id="platform_url"
                    label="Adresse de la plateforme"
                    value={form.data.platform_url}
                    maxLength={500}
                    onChange={(v) => form.setData('platform_url', v)}
                    error={form.errors.platform_url}
                />
                <Field
                    id="deadline_at"
                    label="Date limite de dépôt (heure de Paris)"
                    type="datetime-local"
                    value={form.data.deadline_at}
                    onChange={(v) => form.setData('deadline_at', v)}
                    error={form.errors.deadline_at}
                />
                <Field
                    id="answer_expected_on"
                    label="Réponse attendue le"
                    type="date"
                    value={form.data.answer_expected_on}
                    onChange={(v) => form.setData('answer_expected_on', v)}
                    error={form.errors.answer_expected_on}
                />
                <Choice
                    id="own_role_id"
                    label="Rôle de l’organisme"
                    value={form.data.own_role_id}
                    options={options.roles}
                    none="Non précisé"
                    onChange={(v) => form.setData('own_role_id', v)}
                    error={form.errors.own_role_id}
                />
            </div>
            <LongText id="subject" label="Objet" value={form.data.subject} onChange={(v) => form.setData('subject', v)} error={form.errors.subject} />
            <div className="flex gap-2">
                <Button size="sm" disabled={form.processing} onClick={() => form.put(base_url, { ...keep, onSuccess: onDone })}>
                    Enregistrer
                </Button>
                <Button size="sm" variant="ghost" onClick={onDone}>
                    Annuler
                </Button>
            </div>
        </div>
    );
}

function Lots({ lots, can_edit, base_url, options }: Props) {
    const form = useForm({ number: '', title: '', amount: '', result_id: '' });
    const setResult = (lot: Lot, result_id: string) =>
        router.put(`${base_url}/lots/${lot.id}`, { number: lot.number, title: lot.title, amount: lot.amount, result_id }, keep);

    return (
        <section className="grid gap-2 border-t pt-4" aria-label="Lots">
            <h3 className="font-semibold">Lots</h3>
            {lots.length === 0 && <p className="text-muted-foreground">Aucun lot.</p>}
            {lots.length > 0 && (
                <table className="w-full">
                    <thead className="text-muted-foreground text-left">
                        <tr>
                            <th className="py-2 pr-3 font-semibold">N°</th>
                            <th className="py-2 pr-3 font-semibold">Intitulé</th>
                            <th className="py-2 pr-3 text-right font-semibold">Montant HT</th>
                            <th className="py-2 pr-3 font-semibold">Résultat</th>
                            {can_edit && <th />}
                        </tr>
                    </thead>
                    <tbody>
                        {lots.map((lot) => (
                            <tr key={lot.id} className="border-t">
                                <td className="py-2 pr-3">{lot.number}</td>
                                <td className="py-2 pr-3">{lot.title}</td>
                                <td className="py-2 pr-3 text-right tabular-nums">{lot.amount_label ?? '-'}</td>
                                <td className="py-2 pr-3">
                                    {can_edit ? (
                                        <select
                                            aria-label={`Résultat du lot ${lot.number}`}
                                            className="border-input rounded-md border bg-transparent px-2 py-1"
                                            value={lot.result_id ?? ''}
                                            onChange={(e) => setResult(lot, e.target.value)}
                                        >
                                            {options.results.map((o) => (
                                                <option key={o.value} value={o.value}>
                                                    {o.label}
                                                </option>
                                            ))}
                                        </select>
                                    ) : (
                                        (lot.result ?? '-')
                                    )}
                                </td>
                                {can_edit && (
                                    <td className="py-2 pr-3 text-right tabular-nums">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Supprimer le lot ${lot.number}`}
                                            onClick={() => router.delete(`${base_url}/lots/${lot.id}`, keep)}
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
            {can_edit && (
                <div className="grid items-end gap-2 sm:grid-cols-[1fr_3fr_1fr_auto]">
                    <Field
                        id="lot-number"
                        label="N°"
                        value={form.data.number}
                        maxLength={20}
                        onChange={(v) => form.setData('number', v)}
                        error={form.errors.number}
                    />
                    <Field
                        id="lot-title"
                        label="Intitulé"
                        value={form.data.title}
                        maxLength={200}
                        onChange={(v) => form.setData('title', v)}
                        error={form.errors.title}
                    />
                    <Field
                        id="lot-amount"
                        label="Montant HT (€)"
                        value={form.data.amount}
                        onChange={(v) => form.setData('amount', v)}
                        error={form.errors.amount}
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => form.post(`${base_url}/lots`, { ...keep, onSuccess: () => form.reset() })}
                    >
                        Ajouter le lot
                    </Button>
                </div>
            )}
        </section>
    );
}

function Members({ members, can_edit, base_url, options }: Props) {
    const [picked, setPicked] = useState<Picked | null>(null);
    const defaultRole = options.roles.find((r) => /co-?traitant/i.test(r.label))?.value ?? options.roles[0]?.value ?? '';
    const form = useForm({ organisation_id: '', role_id: defaultRole, share: '' });

    return (
        <section className="grid gap-2 border-t pt-4" aria-label="Groupement">
            <h3 className="font-semibold">Groupement</h3>
            {members.length === 0 && <p className="text-muted-foreground">Aucun autre membre.</p>}
            <ul className="grid gap-1">
                {members.map((m) => (
                    <li key={m.id} className="flex items-center justify-between gap-2">
                        <span>{[m.label, m.role, m.share ? `${m.share.replace('.', ',')} %` : null].filter(Boolean).join(' · ')}</span>
                        {can_edit && (
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={`Retirer ${m.label}`}
                                onClick={() => router.delete(`${base_url}/members/${m.id}`, keep)}
                            >
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {can_edit && (
                <div className="grid items-end gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                    <div className="grid gap-1">
                        <span>Membre</span>
                        <FichePicker
                            id="tender-member"
                            kind="organisation"
                            searchUrl={ORGANISATION_SEARCH_URL}
                            value={picked}
                            onPick={(p) => {
                                setPicked(p);
                                form.setData('organisation_id', p?.id ?? '');
                            }}
                            placeholder="Rechercher une entreprise"
                        />
                        {form.errors.organisation_id && <p className="text-destructive">{form.errors.organisation_id}</p>}
                    </div>
                    <Choice
                        id="tender-member-role"
                        label="Rôle"
                        value={form.data.role_id}
                        options={options.roles}
                        onChange={(v) => form.setData('role_id', v)}
                        error={form.errors.role_id}
                    />
                    <Field
                        id="tender-member-share"
                        label="Part (%)"
                        value={form.data.share}
                        onChange={(v) => form.setData('share', v)}
                        error={form.errors.share}
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() =>
                            form.post(`${base_url}/members`, {
                                ...keep,
                                onSuccess: () => {
                                    form.reset();
                                    setPicked(null);
                                },
                            })
                        }
                    >
                        Ajouter
                    </Button>
                </div>
            )}
        </section>
    );
}

function Documents({ documents, can_edit, base_url }: Props) {
    const missing = documents.filter((d) => !d.provided).length;
    const save = (d: Document, data: { provided: boolean; comment?: string | null; file?: File }) =>
        router.post(
            `${base_url}/documents/${d.id}`,
            { provided: data.provided, comment: data.comment ?? d.comment ?? '', ...(data.file ? { file: data.file } : {}) },
            {
                ...keep,
                forceFormData: data.file !== undefined,
            },
        );

    return (
        <section className="grid gap-2 border-t pt-4" aria-label="Pièces de la réponse">
            <h3 className="font-semibold">
                Pièces de la réponse{' '}
                <span className="text-muted-foreground font-normal">({missing === 0 ? 'toutes fournies' : `${missing} à fournir`})</span>
            </h3>
            <ul className="grid gap-2">
                {documents.map((d) => (
                    <li key={d.id} className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <label className="flex items-center gap-2">
                            <Checkbox checked={d.provided} disabled={!can_edit} onCheckedChange={(v) => save(d, { provided: v === true })} />
                            {d.label}
                        </label>
                        {d.download_url && (
                            <a href={d.download_url} className="text-primary hover:underline">
                                {d.original_name ?? 'Fichier'}
                            </a>
                        )}
                        {can_edit && d.download_url && (
                            <Button variant="ghost" size="sm" onClick={() => router.delete(`${base_url}/documents/${d.id}/file`, keep)}>
                                Retirer le fichier
                            </Button>
                        )}
                        {can_edit && (
                            <input
                                type="file"
                                aria-label={`Fichier : ${d.label}`}
                                className="text-xs"
                                onChange={(e) => {
                                    const file = e.target.files?.[0];
                                    if (file) save(d, { provided: true, file });
                                }}
                            />
                        )}
                        {d.comment && <span className="text-muted-foreground w-full">{d.comment}</span>}
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** On an open opportunity of a funder: « Transformer en appel d'offres ». */
export function TenderConvert({ convert_url }: { convert_url: string }) {
    return (
        <div className="flex flex-wrap items-center gap-3 text-sm">
            <p className="text-muted-foreground">
                L’entreprise est un financeur : cette opportunité peut être suivie comme un appel d’offres (lots, groupement, pièces).
            </p>
            <Button size="sm" variant="outline" onClick={() => router.post(convert_url, {}, keep)}>
                Transformer en appel d’offres
            </Button>
        </div>
    );
}
