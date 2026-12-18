import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/crm';
import { formatCents } from '@/lib/revenue';
import { sendJson } from '@/lib/sessions';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface OpcoInstalment {
    id: string;
    numero: number;
    opens_on: string | null;
    starts_on: string | null;
    ends_on: string | null;
    total_cents: number;
    status: string;
    status_label: string;
    invoice: { id: string; number: string | null; url: string } | null;
}

interface OpcoTransmission {
    id: string;
    invoice_number: string | null;
    status: 'pending' | 'sent' | 'failed';
    stuck: boolean;
    etat_label: string | null;
    paid_on: string | null;
    paid_cents: number | null;
    opco_comment: string | null;
    error: string | null;
}

interface OpcoFunding {
    funding_id: string;
    funder: string;
    linked: {
        id: string;
        connector_label: string;
        numero_externe: string | null;
        numero_deca: string | null;
        etat: string;
        etat_label: string;
        engagement_cents: number | null;
        annex_fees: { nature: string; total_cents: number }[];
        synced_at: string | null;
        last_error: string | null;
    } | null;
    instalments: OpcoInstalment[];
    transmissions: OpcoTransmission[];
    alerts: string[];
}

/** Props of the « OPCO » block (Opco\Blocks\OpcoDossierBlock). */
export interface OpcoDossierBlockProps {
    dossier_id: string;
    fundings: OpcoFunding[];
    can_update: boolean;
    can_bill: boolean;
}

const TRANSMISSION: Record<OpcoTransmission['status'], string> = {
    pending: 'En cours d’envoi',
    sent: 'Transmise',
    failed: 'Échec de transmission',
};

/** The apprenticeship fundings of a dossier followed at their OPCO (API Convergence). */
export function OpcoDossierBlock({ fundings, can_update, can_bill }: OpcoDossierBlockProps) {
    return (
        <div className="grid gap-3">
            {fundings.map((f) => (
                <OpcoFundingPanel key={f.funding_id} funding={f} canUpdate={can_update} canBill={can_bill} />
            ))}
        </div>
    );
}

function OpcoFundingPanel({ funding, canUpdate, canBill }: { funding: OpcoFunding; canUpdate: boolean; canBill: boolean }) {
    const [linking, setLinking] = useState(false);
    const d = funding.linked;
    const post = (url: string, method: 'post' | 'delete' = 'post') => router.visit(url, { method, preserveScroll: true });

    return (
        <div className="grid gap-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p>
                    <span className="font-semibold">{funding.funder}</span>
                    {d && (
                        <span className="text-muted-foreground">
                            {' '}
                            · Dossier n° {d.numero_externe ?? '—'}
                            {d.numero_deca && ` · DECA ${d.numero_deca}`}
                        </span>
                    )}
                </p>
                {d ? <Badge variant="secondary">{d.etat_label}</Badge> : <Badge variant="outline">À relier</Badge>}
            </div>

            {d ? (
                <>
                    <p className="text-muted-foreground">
                        Prise en charge :{' '}
                        <span className="text-foreground tabular-nums">{d.engagement_cents === null ? '—' : formatCents(d.engagement_cents)}</span>
                        {d.annex_fees.length > 0 && (
                            <> · Frais annexes : {d.annex_fees.map((a) => `${a.nature} ${formatCents(a.total_cents)}`).join(', ')}</>
                        )}
                        {d.synced_at && <> · Dernière synchronisation : {formatDate(d.synced_at)}</>}
                    </p>
                    {d.last_error && <p className="text-destructive">{d.last_error}</p>}
                    {funding.alerts.length > 0 && (
                        <Alert variant="destructive">
                            <AlertDescription>
                                <ul className="grid gap-1">
                                    {funding.alerts.map((a) => (
                                        <li key={a}>{a}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    )}
                    {funding.instalments.length > 0 && (
                        <table className="w-full text-left">
                            <thead className="text-muted-foreground">
                                <tr>
                                    <th className="py-1 font-normal">Échéance</th>
                                    <th className="py-1 font-normal">Période</th>
                                    <th className="py-1 text-right font-normal">Montant</th>
                                    <th className="py-1 font-normal">État</th>
                                    <th className="py-1" />
                                </tr>
                            </thead>
                            <tbody>
                                {funding.instalments.map((i) => (
                                    <tr key={i.id} className="border-t">
                                        <td className="py-2">n° {i.numero}</td>
                                        <td className="py-2">
                                            {i.starts_on && i.ends_on ? `${formatDate(i.starts_on)} – ${formatDate(i.ends_on)}` : '—'}
                                        </td>
                                        <td className="py-2 text-right tabular-nums">{formatCents(i.total_cents)}</td>
                                        <td className="py-2">
                                            {i.invoice ? (
                                                <Link href={i.invoice.url} className="text-primary">
                                                    {i.status_label}
                                                    {i.invoice.number && ` (${i.invoice.number})`}
                                                </Link>
                                            ) : (
                                                i.status_label
                                            )}
                                        </td>
                                        <td className="py-2 text-right">
                                            {canBill && i.status === 'open' && (
                                                <span className="flex justify-end gap-2">
                                                    <Button type="button" size="sm" onClick={() => post(`/opco/instalments/${i.id}/draft`)}>
                                                        Créer le brouillon
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => post(`/opco/instalments/${i.id}/portal`)}
                                                    >
                                                        Facturée sur le portail
                                                    </Button>
                                                </span>
                                            )}
                                            {canBill && i.status === 'portal' && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => post(`/opco/instalments/${i.id}/portal`, 'delete')}
                                                >
                                                    Retirer la marque
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    {funding.transmissions.length > 0 && (
                        <div className="grid gap-1">
                            <p className="font-semibold">Factures transmises</p>
                            {funding.transmissions.map((t) => (
                                <div key={t.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        {t.invoice_number ?? 'Facture'} · {t.etat_label ?? TRANSMISSION[t.status]}
                                        {t.paid_on && t.paid_cents !== null && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {formatCents(t.paid_cents)} reçus le {formatDate(t.paid_on)}
                                            </span>
                                        )}
                                        {t.error && <span className="text-destructive"> · {t.error}</span>}
                                    </span>
                                    {canBill && (t.status === 'failed' || t.stuck) && (
                                        <Button type="button" size="sm" variant="outline" onClick={() => post(`/opco/transmissions/${t.id}/retry`)}>
                                            Transmettre
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                    {canUpdate && (
                        <div className="flex flex-wrap gap-2">
                            <Button type="button" size="sm" variant="outline" onClick={() => post(`/opco/dossiers/${d.id}/refresh`)}>
                                Actualiser
                            </Button>
                            {funding.transmissions.length === 0 && (
                                <Button type="button" size="sm" variant="ghost" onClick={() => post(`/opco/dossiers/${d.id}/link`, 'delete')}>
                                    Délier
                                </Button>
                            )}
                        </div>
                    )}
                </>
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-muted-foreground">Ce financement n’est pas encore relié à son dossier chez l’OPCO.</p>
                    {canUpdate && (
                        <Button type="button" size="sm" onClick={() => setLinking(true)}>
                            Relier
                        </Button>
                    )}
                </div>
            )}
            {linking && <LinkDialog fundingId={funding.funding_id} onClose={() => setLinking(false)} />}
        </div>
    );
}

interface Preview {
    numero_externe: string;
    etat_label: string;
    apprentice: string;
    employer: string;
    starts_on: string | null;
    ends_on: string | null;
    matches: boolean;
}

/** « Relier » by hand: the dossier number and the DECA number, a preview read at the OPCO, then the link. */
function LinkDialog({ fundingId, onClose }: { fundingId: string; onClose: () => void }) {
    const [numbers, setNumbers] = useState({ numero_externe: '', numero_deca: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [busy, setBusy] = useState(false);

    const look = async () => {
        setBusy(true);
        const answer = await sendJson<Preview>('POST', `/opco/fundings/${fundingId}/preview`, numbers);
        setBusy(false);
        setErrors(answer.errors);
        setMessage(answer.ok || answer.status === 422 ? null : answer.message);
        setPreview(answer.data);
    };
    const link = () => {
        setBusy(true);
        router.post(`/opco/fundings/${fundingId}/link`, numbers, {
            preserveScroll: true,
            onError: (e) => setErrors(e),
            onSuccess: onClose,
            onFinish: () => setBusy(false),
        });
    };
    const change = (key: 'numero_externe' | 'numero_deca', value: string) => {
        setNumbers({ ...numbers, [key]: value });
        setPreview(null);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Relier au dossier OPCO</DialogTitle>
                    <DialogDescription>Saisissez le numéro du dossier chez l’OPCO et son numéro DECA, puis vérifiez l’aperçu.</DialogDescription>
                </DialogHeader>
                <div className="grid gap-3">
                    <div className="grid gap-1">
                        <Label htmlFor="numero_externe">Numéro du dossier</Label>
                        <Input id="numero_externe" value={numbers.numero_externe} onChange={(e) => change('numero_externe', e.target.value)} />
                        <InputError message={errors.numero_externe} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="numero_deca">Numéro DECA</Label>
                        <Input id="numero_deca" value={numbers.numero_deca} onChange={(e) => change('numero_deca', e.target.value)} />
                        <InputError message={errors.numero_deca} />
                    </div>
                    {message && <p className="text-destructive text-sm">{message}</p>}
                    {preview && (
                        <div className="grid gap-1 rounded-xl border p-3 text-sm">
                            <p>
                                <span className="font-semibold">{preview.apprentice}</span> · {preview.employer}
                            </p>
                            <p className="text-muted-foreground">
                                Dossier n° {preview.numero_externe} · {preview.etat_label}
                                {preview.starts_on && ` · du ${formatDate(preview.starts_on)}`}
                                {preview.ends_on && ` au ${formatDate(preview.ends_on)}`}
                            </p>
                            {!preview.matches && (
                                <p className="text-destructive">
                                    L’apprenti, l’employeur ou la date de début ne correspondent pas au contrat de ce dossier.
                                </p>
                            )}
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Annuler
                    </Button>
                    {preview ? (
                        <Button type="button" disabled={busy} onClick={link}>
                            Relier
                        </Button>
                    ) : (
                        <Button type="button" disabled={busy || numbers.numero_externe === '' || numbers.numero_deca === ''} onClick={look}>
                            Vérifier
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
