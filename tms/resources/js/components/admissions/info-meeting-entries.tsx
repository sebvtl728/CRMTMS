import { textareaClass } from '@/components/admissions/fields';
import { IdScanPanel, type ScannedIdentity } from '@/components/admissions/id-scan-panel';
import { InfoMeetingEntryForm } from '@/components/admissions/info-meeting-entry-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { sendJson } from '@/lib/sessions';
import {
    emptyEntry,
    type EntryData,
    type EntryFormFields,
    type EntryPreview,
    type InfoMeetingEntryRow,
    type TrainingSummaryRow,
    type TypedEntry,
} from '@/types/info-meetings';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCheck, UserPlus } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

const statusLabel: Record<InfoMeetingEntryRow['status'], string> = { pending: 'À vérifier', validated: 'Validée', discarded: 'Écartée' };

/**
 * The records of an information meeting: « à vérifier » first, each opened
 * in a review dialog (similar people, differences, « Remplacer »), plus
 * « Ajouter une personne » for a manager. Refreshed every 10 s on the day.
 */
export function InfoMeetingEntries({
    meetingId,
    entries,
    entryForm,
    trainingSummary,
    live,
    canAdd,
    canValidate,
    canScan,
}: {
    meetingId: string;
    entries: InfoMeetingEntryRow[];
    trainingSummary: TrainingSummaryRow[];
    /** Null without the right to add or validate a record. */
    entryForm: EntryFormFields | null;
    live: boolean;
    canAdd: boolean;
    canValidate: boolean;
    canScan: boolean;
}) {
    const [reviewing, setReviewing] = useState<InfoMeetingEntryRow | null>(null);
    const [adding, setAdding] = useState(false);
    const base = `/admissions/infos-collectives/${meetingId}`;
    const pending = entries.filter((e) => e.status === 'pending').length;

    useEffect(() => {
        if (!live) return;
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['entries', 'counts', 'training_summary'] });
        }, 10000);
        return () => window.clearInterval(timer);
    }, [live]);

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">Fiches reçues</h2>
                {entryForm && (
                    <div className="flex flex-wrap gap-2">
                        {canValidate && pending > 0 && (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    if (window.confirm('Valider toutes les fiches sans personne semblable dans le CRM ?'))
                                        router.post(`${base}/entries/validate-all`, {}, { preserveScroll: true });
                                }}
                            >
                                <CheckCheck className="h-4 w-4" />
                                Valider toutes sans personne semblable
                            </Button>
                        )}
                        {canAdd && (
                            <Button variant="outline" onClick={() => setAdding(true)}>
                                <UserPlus className="h-4 w-4" />
                                Ajouter une personne
                            </Button>
                        )}
                    </div>
                )}
            </div>
            {trainingSummary.some((t) => t.candidatures > 0) && (
                <p className="text-muted-foreground text-sm">
                    Candidatures créées : {trainingSummary.map((t) => `${t.title} (${t.candidatures})`).join(', ')}
                </p>
            )}
            {entries.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucune fiche pour l'instant.</p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {entries.map((e) => (
                        <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                            <div className="flex flex-col">
                                <span className="font-semibold">{e.label}</span>
                                <span className="text-muted-foreground">
                                    {e.birth_date && `Né(e) le ${e.birth_date} · `}
                                    {e.mobile && `${e.mobile} · `}
                                    {e.source === 'staff' ? 'Saisie par un responsable' : 'Saisie sur le lien'} à {e.submitted_at}
                                    {e.status === 'validated' && ` · ${e.candidatures} candidature(s)`}
                                    {e.status === 'pending' && ` · ${e.training_count} formation(s) cochée(s)`}
                                    {e.discard_reason && ` · ${e.discard_reason}`}
                                </span>
                                {e.candidature_links.length > 0 && (
                                    <span className="flex flex-wrap gap-2">
                                        {e.candidature_links.map((c) => (
                                            <Link key={c.url} href={c.url} className="text-primary underline">
                                                {c.number}
                                            </Link>
                                        ))}
                                    </span>
                                )}
                            </div>
                            <div className="flex items-center gap-2">
                                <Badge variant={e.status === 'pending' ? 'destructive' : e.status === 'validated' ? 'secondary' : 'outline'}>
                                    {statusLabel[e.status]}
                                </Badge>
                                {e.status === 'pending' && entryForm && canValidate && (
                                    <Button size="sm" onClick={() => setReviewing(e)}>
                                        Vérifier
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {reviewing && entryForm && <ReviewDialog base={base} entry={reviewing} fields={entryForm} onClose={() => setReviewing(null)} />}
            {adding && entryForm && (
                <AddDialog meetingId={meetingId} base={base} fields={entryForm} canScan={canScan} onClose={() => setAdding(false)} />
            )}
        </section>
    );
}

function ReviewDialog({ base, entry, fields, onClose }: { base: string; entry: InfoMeetingEntryRow; fields: EntryFormFields; onClose: () => void }) {
    /** Undefined: nothing chosen yet (never « new person » by default when similar people exist). */
    const [personId, setPersonId] = useState<string | null | undefined>(undefined);
    const [correcting, setCorrecting] = useState(false);
    const [preview, setPreview] = useState<EntryPreview | null>(null);
    const [replace, setReplace] = useState<string[]>([]);
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const query = personId ? `?person_id=${encodeURIComponent(personId)}` : '';
        sendJson<EntryPreview>('GET', `${base}/entries/${entry.id}/preview${query}`).then((answer) => {
            if (answer.ok && answer.data) {
                setPreview(answer.data);
                if (answer.data.linked) setPersonId(answer.data.linked.person_id);
                else if (personId === undefined && answer.data.similar.length === 0) setPersonId(null);
            } else setError(answer.message);
        });
        setReplace([]);
    }, [base, entry.id, personId, correcting]);

    const done = {
        preserveScroll: true,
        onSuccess: onClose,
        onError: (e: Record<string, string>) => setError(Object.values(e)[0] ?? null),
        onFinish: () => setBusy(false),
    };
    const validate = () => {
        setBusy(true);
        router.post(`${base}/entries/${entry.id}/validate`, { person_id: personId, replace }, done);
    };
    const discard = () => {
        setBusy(true);
        router.post(`${base}/entries/${entry.id}/discard`, { reason }, done);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Vérifier la fiche de {entry.label}</DialogTitle>
                    <DialogDescription>Une candidature « Identifié » sera créée pour chaque formation cochée.</DialogDescription>
                </DialogHeader>
                {preview === null ? (
                    <p className="text-muted-foreground text-sm">{error ?? 'Chargement…'}</p>
                ) : correcting ? (
                    <CorrectForm base={base} entryId={entry.id} fields={fields} typed={preview.entry} onDone={() => setCorrecting(false)} />
                ) : (
                    <div className="flex flex-col gap-4 text-sm">
                        <TypedRecord typed={preview.entry} onCorrect={() => setCorrecting(true)} />
                        {preview.linked ? (
                            <div className="flex flex-col gap-1">
                                <p className="font-semibold">Personne</p>
                                <p>
                                    Fiche remplie sur son lien personnel : {preview.linked.label} ({preview.linked.number}). La candidature sera
                                    complétée.
                                </p>
                            </div>
                        ) : (
                            <fieldset className="flex flex-col gap-2">
                                <legend className="mb-1 font-semibold">Personne</legend>
                                {preview.similar.length === 0 && <p className="text-muted-foreground">Aucune personne semblable dans le CRM.</p>}
                                <label className="flex items-center gap-2">
                                    <input type="radio" name="person" checked={personId === null} onChange={() => setPersonId(null)} />
                                    Créer une nouvelle personne
                                </label>
                                {preview.similar.map((p) => (
                                    <label key={p.id} className="flex items-center gap-2">
                                        <input type="radio" name="person" checked={personId === p.id} onChange={() => setPersonId(p.id)} />
                                        {[p.first_name, p.last_name].filter(Boolean).join(' ')}
                                        {p.birth_date &&
                                            ` · né(e) le ${new Date(`${p.birth_date}T00:00:00Z`).toLocaleDateString('fr-FR', { timeZone: 'UTC' })}`}
                                        {p.organisation_label && ` · ${p.organisation_label}`}
                                    </label>
                                ))}
                            </fieldset>
                        )}
                        {personId && (
                            <div className="flex flex-col gap-2">
                                <p className="font-semibold">Différences avec la fiche du CRM</p>
                                {!preview.can_update_person && (
                                    <p className="text-muted-foreground">
                                        Vous ne pouvez pas modifier cette personne : seules les candidatures seront créées.
                                    </p>
                                )}
                                {preview.differences.length === 0 ? (
                                    <p className="text-muted-foreground">Aucune différence. Les champs vides du CRM seront complétés.</p>
                                ) : (
                                    <table className="w-full text-left">
                                        <thead className="text-muted-foreground">
                                            <tr>
                                                <th className="py-1">Champ</th>
                                                <th className="py-1">CRM</th>
                                                <th className="py-1">Fiche reçue</th>
                                                <th className="py-1">Remplacer</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.differences.map((d) => (
                                                <tr key={d.field} className="border-t">
                                                    <td className="py-1">{d.label}</td>
                                                    <td className="py-1">{d.crm}</td>
                                                    <td className="py-1">{d.entry}</td>
                                                    <td className="py-1">
                                                        <Checkbox
                                                            aria-label={`Remplacer ${d.label}`}
                                                            disabled={!preview.can_update_person}
                                                            checked={replace.includes(d.field)}
                                                            onCheckedChange={(v) =>
                                                                setReplace((r) => (v ? [...r, d.field] : r.filter((f) => f !== d.field)))
                                                            }
                                                        />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </div>
                        )}
                        <div className="grid gap-1">
                            <Label htmlFor="discard-reason">Motif pour écarter (facultatif)</Label>
                            <textarea
                                id="discard-reason"
                                className={textareaClass}
                                maxLength={300}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                        </div>
                        {error && <p className="text-destructive text-sm">{error}</p>}
                    </div>
                )}
                <DialogFooter className="gap-2">
                    <Button variant="outline" disabled={busy || correcting} onClick={discard}>
                        Écarter
                    </Button>
                    <Button disabled={busy || preview === null || correcting || personId === undefined} onClick={validate}>
                        Valider
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function TypedRecord({ typed, onCorrect }: { typed: TypedEntry; onCorrect: () => void }) {
    const rows: [string, string | null | undefined][] = [
        ['Nom', [typed.civility, typed.first_name, typed.last_name].filter(Boolean).join(' ')],
        ['Date de naissance', typed.birth_date ? new Date(`${typed.birth_date}T00:00:00Z`).toLocaleDateString('fr-FR', { timeZone: 'UTC' }) : null],
        ['Portable', typed.mobile],
        ['E-mail', typed.email],
        ['Adresse', [typed.address_line1, typed.address_line2, [typed.postal_code, typed.city].filter(Boolean).join(' ')].filter(Boolean).join(', ')],
        ['Situation', typed.professional_situation],
        ['Niveau de diplôme', typed.education_level],
        ['Dernier diplôme', typed.last_diploma],
        ['Identifiant France Travail', typed.france_travail_id],
        ['Formations', typed.training_titles.join(', ')],
        ...(typed.region_rows ?? []).map((r): [string, string] => [r.label, r.value]),
    ];

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center justify-between">
                <p className="font-semibold">Fiche saisie</p>
                <Button size="sm" variant="outline" onClick={onCorrect}>
                    Corriger
                </Button>
            </div>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                {rows
                    .filter(([, v]) => v)
                    .map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd>{value}</dd>
                        </div>
                    ))}
            </dl>
        </div>
    );
}

function CorrectForm({
    base,
    entryId,
    fields,
    typed,
    onDone,
}: {
    base: string;
    entryId: string;
    fields: EntryFormFields;
    typed: TypedEntry;
    onDone: () => void;
}) {
    const start = emptyEntry();
    (Object.keys(start) as (keyof EntryData)[]).forEach((key) => {
        const value = typed[key as keyof TypedEntry];
        if (value !== null && value !== undefined) (start as Record<string, unknown>)[key] = value;
    });
    const form = useForm<EntryData>(start);

    return (
        <div className="flex flex-col gap-3">
            <InfoMeetingEntryForm
                fields={fields}
                data={form.data}
                setField={(key, value) => form.setData(key, value)}
                errors={form.errors as Record<string, string | undefined>}
                withConsent={false}
            />
            <div className="flex justify-end gap-2">
                <Button variant="outline" onClick={onDone}>
                    Annuler
                </Button>
                <Button
                    disabled={form.processing}
                    onClick={() => form.put(`${base}/entries/${entryId}`, { preserveScroll: true, preserveState: true, onSuccess: onDone })}
                >
                    Enregistrer la correction
                </Button>
            </div>
        </div>
    );
}

function AddDialog({
    meetingId,
    base,
    fields,
    canScan,
    onClose,
}: {
    meetingId: string;
    base: string;
    fields: EntryFormFields;
    canScan: boolean;
    onClose: () => void;
}) {
    const form = useForm<EntryData>(emptyEntry());
    const submit = () => form.post(`${base}/entries`, { preserveScroll: true, onSuccess: onClose });
    const { setData } = form;
    const fill = useCallback(
        (identity: ScannedIdentity) =>
            setData((data) => ({
                ...data,
                ...Object.fromEntries(Object.entries(identity).filter(([, value]) => typeof value === 'string' && value !== '')),
            })),
        [setData],
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Ajouter une personne</DialogTitle>
                    <DialogDescription>Recueillez son accord à l'oral avant de transmettre sa fiche.</DialogDescription>
                </DialogHeader>
                {canScan && <IdScanPanel meetingId={meetingId} onRead={fill} />}
                <InfoMeetingEntryForm
                    fields={fields}
                    data={form.data}
                    setField={(key, value) => form.setData(key, value)}
                    errors={form.errors as Record<string, string | undefined>}
                    withConsent={false}
                />
                <DialogFooter>
                    <Button disabled={form.processing} onClick={submit}>
                        Enregistrer
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
