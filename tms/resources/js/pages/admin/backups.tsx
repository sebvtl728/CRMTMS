import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { EncryptionUnavailable, encryptForServer } from '@/lib/encrypt-for-server';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { FormEventHandler, useEffect, useState } from 'react';

interface Last {
    finished_at: string;
    success: boolean;
    error: string | null;
    version: string | null;
    size: string | null;
    snapshot: string | null;
    remote: { configured: boolean; success: boolean | null; host: string | null; folder: string | null; last_success_at: string | null };
}

interface Snapshot {
    id: string;
    time: string;
    tags: string[];
}

type OpsState = 'pending' | 'running' | 'done' | 'failed';

interface Nas {
    state: OpsState;
    action: 'connect' | 'disconnect' | null;
    message: string | null;
    finished_at: string | null;
    host: string | null;
    folder: string | null;
    fingerprint: string | null;
    fingerprint_changed: boolean;
    pending: boolean;
}

interface ExportState {
    state: OpsState;
    message: string | null;
    size: string | null;
    expires_at: string | null;
    mine: boolean;
    requested_by: string | null;
    pending: boolean;
}

interface BackupsProps {
    last: Last | null;
    stale: boolean;
    snapshots: Snapshot[];
    running: boolean;
    pending: boolean;
    /** A request is still waiting after 10 minutes: no unit of the server consumes it. */
    request_stale: boolean;
    status?: string;
    /** Public key of the server (null: the server was not updated yet). */
    request_key: string | null;
    password_confirmed: boolean;
    remote_failed: boolean;
    nas: Nas | null;
    export: ExportState | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sauvegardes', href: '/admin/backups' }];

const dateTime = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Europe/Paris' });

function remoteLabel(remote: Last['remote']): string {
    if (!remote.configured) return 'Non configurée';
    if (remote.success === null) return 'Configurée, résultat inconnu';
    return remote.success ? 'Configurée, dernière copie réussie' : 'Configurée, dernière copie échouée';
}

/** While a backup is requested or running, the page reloads its state every 15 seconds. */
const POLL_MS = 15000;

/** While a NAS or export request is waiting or running, every 5 seconds. */
const OPS_POLL_MS = 5000;

const OPS_PROPS = ['last', 'running', 'pending', 'remote_failed', 'nas', 'export', 'snapshots', 'stale'];

const NOT_READY = "Le serveur n'est pas prêt : mettez-le à jour (« sudo /opt/tms/ops/update.sh »), puis rechargez la page.";

function encryptionError(e: unknown): string {
    return e instanceof EncryptionUnavailable
        ? 'Le mot de passe ne peut pas être protégé sur cette page : ouvrez Octopus-ERP par son adresse en « https:// ».'
        : "Le mot de passe n'a pas pu être protégé : rechargez la page et recommencez.";
}

function inProgress(state: OpsState | undefined): boolean {
    return state === 'pending' || state === 'running';
}

function ConfirmFirst() {
    return (
        <div className="flex flex-col items-start gap-2 text-sm">
            <p className="text-muted-foreground">Pour régler le NAS ou préparer un export, confirmez d&apos;abord votre mot de passe Octopus-ERP.</p>
            <Button asChild variant="outline">
                <Link href={route('admin.backups.confirm')}>Confirmer mon mot de passe</Link>
            </Button>
        </div>
    );
}

function NasSection({
    nas,
    remote,
    lastRunAt,
    remoteFailed,
    requestKey,
    confirmed,
}: {
    nas: Nas | null;
    remote: Last['remote'] | null;
    lastRunAt: string | null;
    remoteFailed: boolean;
    requestKey: string | null;
    confirmed: boolean;
}) {
    const configured = remote?.configured ?? false;
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [host, setHost] = useState(remote?.host ?? nas?.host ?? '');
    const [port, setPort] = useState('22');
    const [user, setUser] = useState('tms-backup');
    const [folder, setFolder] = useState(remote?.folder ?? nas?.folder ?? 'tms-backups');
    const [password, setPassword] = useState('');
    const [accept, setAccept] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const busy = inProgress(nas?.state) || sending;

    const connect: FormEventHandler = async (e) => {
        e.preventDefault();
        if (requestKey === null) return;
        setError(null);
        setSending(true);
        let cipher: string;
        try {
            cipher = await encryptForServer(requestKey, password);
        } catch (err) {
            setError(encryptionError(err));
            setSending(false);
            return;
        }
        router.post(
            route('admin.backups.nas'),
            { host, port: Number(port), user, folder, password_encrypted: cipher, accept_new_host_key: accept },
            { preserveScroll: true, onSuccess: () => setPassword(''), onFinish: () => setSending(false) },
        );
    };

    const disconnect = () => {
        if (!window.confirm('Arrêter la copie des sauvegardes sur le NAS ? Les sauvegardes déjà copiées restent sur le NAS.')) return;
        router.post(route('admin.backups.nas.disconnect'), {}, { preserveScroll: true });
    };

    const shownHost = remote?.host ?? nas?.host ?? null;
    const shownFolder = remote?.host ? remote.folder : (nas?.folder ?? null);
    const summary = !configured
        ? 'Non réglée : les sauvegardes restent seulement sur ce serveur.'
        : remoteFailed
          ? 'Réglée : la dernière copie a échoué. Vérifiez que le NAS est allumé et joignable, puis recommencez le branchement si besoin.'
          : 'Réglée.';

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">Copie sur le NAS</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <p className="text-sm">{summary}</p>
                {configured && (
                    <dl className="grid max-w-xl grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                        {shownHost && (
                            <>
                                <dt className="text-muted-foreground">Adresse du NAS</dt>
                                <dd className="font-mono">{shownHost}</dd>
                            </>
                        )}
                        {shownFolder && (
                            <>
                                <dt className="text-muted-foreground">Dossier</dt>
                                <dd className="font-mono">{shownFolder}</dd>
                            </>
                        )}
                        <dt className="text-muted-foreground">Dernière copie réussie</dt>
                        <dd>{remote?.last_success_at ? dateTime.format(new Date(remote.last_success_at)) : 'Aucune connue'}</dd>
                        {remoteFailed && lastRunAt && (
                            <>
                                <dt className="text-muted-foreground">Dernier essai</dt>
                                <dd>Échoué le {dateTime.format(new Date(lastRunAt))}</dd>
                            </>
                        )}
                    </dl>
                )}

                {inProgress(nas?.state) && (
                    <p className="text-muted-foreground text-sm">{nas?.action === 'disconnect' ? 'Arrêt en cours…' : 'Branchement en cours…'}</p>
                )}
                {nas?.state === 'failed' && nas.message && (
                    <Alert variant="destructive">
                        <AlertDescription>{nas.message}</AlertDescription>
                    </Alert>
                )}
                {nas?.state === 'done' && nas.message && <p className="text-sm">{nas.message}</p>}
                {nas?.fingerprint && (
                    <p className="text-muted-foreground text-xs">
                        Code de sécurité du NAS : <span className="font-mono">{nas.fingerprint}</span>
                    </p>
                )}

                {requestKey === null ? (
                    <p className="text-muted-foreground text-sm">{NOT_READY}</p>
                ) : !confirmed ? (
                    <ConfirmFirst />
                ) : (
                    <>
                        <form onSubmit={connect} className="grid max-w-xl gap-3" autoComplete="off">
                            <div className="grid gap-1.5">
                                <Label htmlFor="nas-host">Adresse du NAS</Label>
                                <Input id="nas-host" value={host} onChange={(e) => setHost(e.target.value)} placeholder="192.168.1.20" required />
                                <InputError message={errors.host} />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="nas-port">Port</Label>
                                    <Input id="nas-port" inputMode="numeric" value={port} onChange={(e) => setPort(e.target.value)} required />
                                    <InputError message={errors.port} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="nas-user">Utilisateur du NAS</Label>
                                    <Input id="nas-user" value={user} onChange={(e) => setUser(e.target.value)} required />
                                    <InputError message={errors.user} />
                                </div>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="nas-folder">Dossier partagé</Label>
                                <Input id="nas-folder" value={folder} onChange={(e) => setFolder(e.target.value)} required />
                                <InputError message={errors.folder} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="nas-password">Mot de passe de l&apos;utilisateur du NAS</Label>
                                <Input
                                    id="nas-password"
                                    type="password"
                                    autoComplete="new-password"
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    required
                                />
                                <p className="text-muted-foreground text-xs">
                                    Utilisé une seule fois pour installer la clé du serveur sur le NAS ; il n&apos;est gardé nulle part.
                                </p>
                                <InputError message={errors.password_encrypted ?? error ?? undefined} />
                            </div>
                            {nas?.fingerprint_changed && (
                                <div className="flex items-center gap-2">
                                    <Checkbox id="nas-accept" checked={accept} onCheckedChange={(v) => setAccept(v === true)} />
                                    <Label htmlFor="nas-accept">J&apos;ai réinstallé ou remplacé ce NAS</Label>
                                </div>
                            )}
                            <InputError message={errors.request} />
                            <div>
                                <Button type="submit" disabled={busy}>
                                    Brancher le NAS
                                </Button>
                            </div>
                        </form>
                        {configured && (
                            <div>
                                <Button type="button" variant="outline" onClick={disconnect} disabled={busy}>
                                    Arrêter la copie sur le NAS
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </CardContent>
        </Card>
    );
}

function ExportSection({ state, requestKey, confirmed }: { state: ExportState | null; requestKey: string | null; confirmed: boolean }) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [password, setPassword] = useState('');
    const [again, setAgain] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const busy = inProgress(state?.state) || sending;

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        if (requestKey === null) return;
        if (password.length < 12) return setError('Le mot de passe doit contenir au moins 12 caractères.');
        if (password !== again) return setError('Les deux mots de passe ne sont pas identiques.');
        setError(null);
        setSending(true);
        let cipher: string;
        try {
            cipher = await encryptForServer(requestKey, password);
        } catch (err) {
            setError(encryptionError(err));
            setSending(false);
            return;
        }
        router.post(
            route('admin.backups.export'),
            { password_encrypted: cipher },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPassword('');
                    setAgain('');
                },
                onFinish: () => setSending(false),
            },
        );
    };

    const until = state?.expires_at ? dateTime.format(new Date(state.expires_at)) : null;

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">Exporter pour déménager</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <p className="text-muted-foreground max-w-xl text-sm">
                    L&apos;export contient toutes les données d&apos;Octopus-ERP, protégées par le mot de passe que vous choisissez : sans lui, le
                    fichier est illisible, et il n&apos;est gardé nulle part. Pour un vrai déménagement, faites l&apos;export en dernier, hors des
                    heures de travail, puis suivez la procédure d&apos;import du guide d&apos;installation.
                </p>

                {inProgress(state?.state) && (
                    <p className="text-muted-foreground text-sm">Préparation de l&apos;export… cela peut prendre plusieurs minutes.</p>
                )}
                {state?.state === 'failed' && state.message && (
                    <Alert variant="destructive">
                        <AlertDescription>{state.message}</AlertDescription>
                    </Alert>
                )}
                {state?.state === 'done' &&
                    (state.mine ? (
                        <div className="flex flex-col items-start gap-2 text-sm">
                            <p>
                                Votre export est prêt{state.size ? ` (${state.size})` : ''}
                                {until ? `, disponible jusqu'au ${until}` : ''}.
                            </p>
                            <Button asChild>
                                <a href={route('admin.backups.export.download')}>Télécharger</a>
                            </Button>
                        </div>
                    ) : (
                        <p className="text-sm">
                            Un export préparé par {state.requested_by ?? 'un autre administrateur'} est disponible{until ? ` jusqu'au ${until}` : ''}.
                        </p>
                    ))}

                {requestKey === null ? (
                    <p className="text-muted-foreground text-sm">{NOT_READY}</p>
                ) : !confirmed ? (
                    <ConfirmFirst />
                ) : (
                    <form onSubmit={submit} className="grid max-w-xl gap-3" autoComplete="off">
                        <div className="grid gap-1.5">
                            <Label htmlFor="export-password">Mot de passe de l&apos;export (12 caractères minimum)</Label>
                            <Input
                                id="export-password"
                                type="password"
                                autoComplete="new-password"
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                required
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="export-again">Mot de passe, encore une fois</Label>
                            <Input
                                id="export-again"
                                type="password"
                                autoComplete="new-password"
                                value={again}
                                onChange={(e) => setAgain(e.target.value)}
                                required
                            />
                            <InputError message={error ?? errors.password_encrypted ?? errors.request} />
                        </div>
                        <div>
                            <Button type="submit" disabled={busy}>
                                Préparer l&apos;export
                            </Button>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

export default function Backups(props: BackupsProps) {
    const { last, stale, snapshots, running, pending, request_stale } = props;
    const { post, processing, errors } = useForm<{ request?: string }>({});
    const busy = running || pending;
    const { start, stop } = usePoll(POLL_MS, { only: ['last', 'stale', 'snapshots', 'running', 'pending', 'request_stale'] }, { autoStart: false });

    useEffect(() => {
        if (busy) start();
        else stop();
        return stop;
    }, [busy, start, stop]);

    const opsBusy = inProgress(props.nas?.state) || inProgress(props.export?.state);
    const { start: opsStart, stop: opsStop } = usePoll(OPS_POLL_MS, { only: OPS_PROPS }, { autoStart: false });
    useEffect(() => {
        if (opsBusy) opsStart();
        else opsStop();
        return opsStop;
    }, [opsBusy, opsStart, opsStop]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.backups.request'), { preserveScroll: true });
    };

    const label = running ? 'Sauvegarde en cours…' : pending ? 'Sauvegarde demandée…' : 'Sauvegarder maintenant';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sauvegardes" />

            <div className="flex flex-col gap-6 p-4">
                <Heading title="Sauvegardes" description="État des sauvegardes de votre serveur" />

                {last === null ? (
                    <Alert variant="destructive">
                        <AlertDescription>Aucune sauvegarde connue. Vérifiez que les sauvegardes automatiques fonctionnent.</AlertDescription>
                    </Alert>
                ) : (
                    <>
                        {!last.success && (
                            <Alert variant="destructive">
                                <AlertDescription>La dernière sauvegarde a échoué{last.error ? ` : ${last.error}` : '.'}</AlertDescription>
                            </Alert>
                        )}
                        {last.success && stale && (
                            <Alert variant="destructive">
                                <AlertDescription>La dernière sauvegarde réussie date de plus de 36 heures.</AlertDescription>
                            </Alert>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Dernière sauvegarde</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid max-w-xl grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                                    <dt className="text-muted-foreground">Date</dt>
                                    <dd>{dateTime.format(new Date(last.finished_at))}</dd>
                                    <dt className="text-muted-foreground">Résultat</dt>
                                    <dd>{last.success ? 'Réussie' : 'Échouée'}</dd>
                                    {last.size && (
                                        <>
                                            <dt className="text-muted-foreground">Taille</dt>
                                            <dd>{last.size}</dd>
                                        </>
                                    )}
                                    {last.version && (
                                        <>
                                            <dt className="text-muted-foreground">Version</dt>
                                            <dd>{last.version}</dd>
                                        </>
                                    )}
                                    {last.snapshot && (
                                        <>
                                            <dt className="text-muted-foreground">Identifiant</dt>
                                            <dd className="font-mono">{last.snapshot}</dd>
                                        </>
                                    )}
                                    <dt className="text-muted-foreground">Copie hors site</dt>
                                    <dd>{remoteLabel(last.remote)}</dd>
                                </dl>
                            </CardContent>
                        </Card>
                    </>
                )}

                {request_stale && !running && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            La demande n&apos;a pas été prise en charge par le serveur. Vous pouvez la renouveler ; si le problème persiste,
                            l&apos;administrateur du serveur doit vérifier la sauvegarde à la demande (guide d&apos;installation, section «
                            Sauvegardes »).
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} className="flex flex-col items-start gap-2">
                    <Button type="submit" disabled={busy || processing}>
                        {label}
                    </Button>
                    <InputError message={errors.request} />
                </form>

                <NasSection
                    nas={props.nas}
                    remote={last?.remote ?? null}
                    lastRunAt={last?.finished_at ?? null}
                    remoteFailed={props.remote_failed}
                    requestKey={props.request_key}
                    confirmed={props.password_confirmed}
                />

                <ExportSection state={props.export} requestKey={props.request_key} confirmed={props.password_confirmed} />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Sauvegardes disponibles</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {snapshots.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Aucune sauvegarde dans la liste.</p>
                        ) : (
                            <ul className="divide-y">
                                {snapshots.map((snapshot) => (
                                    <li key={snapshot.id} className="flex flex-wrap items-center gap-3 py-2 text-sm">
                                        <span>{dateTime.format(new Date(snapshot.time))}</span>
                                        <span className="text-muted-foreground font-mono">{snapshot.id}</span>
                                        {snapshot.tags.map((tag) => (
                                            <Badge key={tag} variant="secondary">
                                                {tag}
                                            </Badge>
                                        ))}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <p className="text-muted-foreground max-w-xl text-sm">
                    Conservez le mot de passe des sauvegardes et la clé de l&apos;application hors du serveur : sans eux, une sauvegarde ne peut pas
                    être restaurée. Voir le guide d&apos;installation (section « Sauvegardes »).
                </p>
            </div>
        </AppLayout>
    );
}
