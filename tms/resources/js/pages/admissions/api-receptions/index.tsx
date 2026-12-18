import { textareaClass } from '@/components/admissions/fields';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { sendJson } from '@/lib/sessions';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type SimilarPerson } from '@/types/info-meetings';
import { Head, router, usePage } from '@inertiajs/react';
import { CheckCheck } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ReceptionRow {
    id: string;
    kind: 'candidature' | 'trainee_list';
    batch_id: string | null;
    batch_ref: string | null;
    reference: string | null;
    received_at: string;
    key: string;
    training: string | null;
    session: string | null;
    name: string;
}

interface ReceivedData {
    civility?: string | null;
    first_name?: string | null;
    last_name?: string | null;
    email?: string | null;
    mobile?: string | null;
    birth_date?: string | null;
    address_line1?: string | null;
    postal_code?: string | null;
    city?: string | null;
    message?: string | null;
}

interface ReceptionPreview {
    entry: ReceivedData;
    similar: SimilarPerson[];
    differences: { field: string; label: string; crm: string; entry: string }[];
    can_update_person: boolean;
}

const BASE = '/admissions/recues-api';

const breadcrumbs: BreadcrumbItem[] = [{ title: "Reçues par l'API", href: BASE }];

const dateTime = (iso: string) =>
    new Date(iso).toLocaleString('fr-FR', {
        timeZone: 'Europe/Paris',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });

const day = (ymd: string) => new Date(`${ymd}T00:00:00Z`).toLocaleDateString('fr-FR', { timeZone: 'UTC' });

/**
 * Admissions › « Reçues par l'API »: the candidatures and trainee-list lines
 * sent by the web site or a funder, each checked in a dialog (similar
 * people, differences, « Remplacer ») then validated or discarded.
 */
export default function ApiReceptionsIndex({ receptions, total }: { receptions: ReceptionRow[]; total: number }) {
    const { flash } = usePage<SharedData & { flash?: { status?: string | null } }>().props;
    const [reviewing, setReviewing] = useState<ReceptionRow | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Reçues par l'API" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Reçues par l'API"
                        description="Candidatures et listes de stagiaires envoyées par le site web ou un commanditaire, à vérifier avant de créer la candidature"
                    />
                    {receptions.length > 0 && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                if (window.confirm('Valider toutes les réceptions sans personne semblable dans le CRM ?'))
                                    router.post(`${BASE}/validate-all`, {}, { preserveScroll: true });
                            }}
                        >
                            <CheckCheck className="h-4 w-4" />
                            Valider sans vérification
                        </Button>
                    )}
                </div>
                {flash?.status && <p className="text-primary text-sm">{flash.status}</p>}
                {receptions.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Aucune réception à vérifier.</p>
                ) : (
                    <>
                        {total > receptions.length && (
                            <p className="text-muted-foreground text-sm">
                                {receptions.length} réceptions affichées sur {total} : les plus anciennes d'abord.
                            </p>
                        )}
                        <ul className="divide-y rounded-lg border">
                            {receptions.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                    <div className="flex flex-col">
                                        <span className="font-semibold">{r.name || 'Sans nom'}</span>
                                        <span className="text-muted-foreground">
                                            {dateTime(r.received_at)} · {r.key}
                                            {r.training && ` · ${r.training}`}
                                            {r.session && ` · ${r.session}`}
                                            {r.kind === 'trainee_list' && r.batch_ref && ` · liste ${r.batch_ref}`}
                                            {r.reference && ` · réf. ${r.reference}`}
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge variant="outline">{r.kind === 'candidature' ? 'Candidature' : 'Liste'}</Badge>
                                        <Button size="sm" onClick={() => setReviewing(r)}>
                                            Vérifier
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
            {reviewing && <ReviewDialog reception={reviewing} onClose={() => setReviewing(null)} />}
        </AppLayout>
    );
}

function ReviewDialog({ reception, onClose }: { reception: ReceptionRow; onClose: () => void }) {
    /** Undefined: nothing chosen yet (never « new person » by default when similar people exist). */
    const [personId, setPersonId] = useState<string | null | undefined>(undefined);
    const [preview, setPreview] = useState<ReceptionPreview | null>(null);
    const [replace, setReplace] = useState<string[]>([]);
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const query = personId ? `?person_id=${encodeURIComponent(personId)}` : '';
        sendJson<ReceptionPreview>('GET', `${BASE}/${reception.id}/preview${query}`).then((answer) => {
            if (answer.ok && answer.data) {
                setPreview(answer.data);
                if (personId === undefined && answer.data.similar.length === 0) setPersonId(null);
            } else setError(answer.message);
        });
        setReplace([]);
    }, [reception.id, personId]);

    const done = {
        preserveScroll: true,
        onSuccess: onClose,
        onError: (e: Record<string, string>) => setError(Object.values(e)[0] ?? null),
        onFinish: () => setBusy(false),
    };
    const entry = preview?.entry;
    const rows: [string, string | null | undefined][] = entry
        ? [
              ['Nom', [entry.civility, entry.first_name, entry.last_name].filter(Boolean).join(' ')],
              ['Date de naissance', entry.birth_date ? day(entry.birth_date) : null],
              ['Portable', entry.mobile],
              ['E-mail', entry.email],
              ['Adresse', [entry.address_line1, [entry.postal_code, entry.city].filter(Boolean).join(' ')].filter(Boolean).join(', ')],
              ['Formation', reception.training],
              ['Session visée', reception.session],
              ['Message', entry.message],
          ]
        : [];

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Vérifier la réception de {reception.name || 'cette personne'}</DialogTitle>
                    <DialogDescription>
                        {reception.training
                            ? `Une candidature « Identifié » sera créée pour ${reception.training}.`
                            : 'Sans formation : seule la personne sera créée ou complétée.'}
                    </DialogDescription>
                </DialogHeader>
                {preview === null ? (
                    <p className="text-muted-foreground text-sm">{error ?? 'Chargement…'}</p>
                ) : (
                    <div className="flex flex-col gap-4 text-sm">
                        <div className="flex flex-col gap-2">
                            <p className="font-semibold">Reçu de {reception.key}</p>
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                                {rows
                                    .filter(([, v]) => v)
                                    .map(([label, value]) => (
                                        <div key={label} className="contents">
                                            <dt className="text-muted-foreground">{label}</dt>
                                            <dd className="whitespace-pre-line">{value}</dd>
                                        </div>
                                    ))}
                            </dl>
                        </div>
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
                                    {p.birth_date && ` · né(e) le ${day(p.birth_date)}`}
                                    {p.organisation_label && ` · ${p.organisation_label}`}
                                </label>
                            ))}
                        </fieldset>
                        {personId && (
                            <div className="flex flex-col gap-2">
                                <p className="font-semibold">Différences avec la fiche du CRM</p>
                                {!preview.can_update_person && (
                                    <p className="text-muted-foreground">
                                        Vous ne pouvez pas modifier cette personne : seule la candidature sera créée.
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
                                                <th className="py-1">Reçu</th>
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
                    <Button
                        variant="outline"
                        disabled={busy}
                        onClick={() => {
                            if (!window.confirm('Écarter cette réception ? Les données reçues seront effacées.')) return;
                            setBusy(true);
                            router.post(`${BASE}/${reception.id}/discard`, { reason }, done);
                        }}
                    >
                        Écarter
                    </Button>
                    <Button
                        disabled={busy || preview === null || personId === undefined}
                        onClick={() => {
                            setBusy(true);
                            router.post(`${BASE}/${reception.id}/validate`, { person_id: personId, replace }, done);
                        }}
                    >
                        Valider
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
