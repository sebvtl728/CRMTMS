import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/crm';
import { formatCents } from '@/lib/revenue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface FundingToLink {
    funding_id: string;
    dossier_id: string;
    dossier_number: string;
    apprentice: string;
    employer: string;
    dossier_url: string;
}

interface UnknownDossier {
    id: string;
    connector: string;
    numero_externe: string | null;
    numero_deca: string | null;
    etat_label: string;
}

interface OpenInstalment {
    id: string;
    dossier_number: string;
    dossier_url: string;
    numero: number;
    opens_on: string | null;
    total_cents: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dossiers OPCO à relier', href: '/opco/a-relier' }];

const th = 'px-3 py-2.5 font-semibold';
const td = 'px-3 py-2.5';

function Empty({ children }: { children: string }) {
    return <div className="text-muted-foreground bg-muted rounded-lg p-8 text-center text-sm">{children}</div>;
}

/** « Dossiers OPCO à relier » and, with ?echeances=1, the opened OPCO instalments not invoiced yet. */
export default function OpcoToLink({
    fundings,
    unknown,
    instalments,
}: {
    fundings: FundingToLink[];
    unknown: UnknownDossier[];
    instalments: OpenInstalment[] | null;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dossiers OPCO à relier" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Dossiers OPCO à relier"
                    description="Reliez chaque financement à son dossier chez l'OPCO depuis le bloc « OPCO » du dossier (bouton « Relier »)."
                />

                {instalments !== null && (
                    <section className="grid gap-2">
                        <h2 className="font-semibold">Échéances ouvertes non facturées</h2>
                        {instalments.length === 0 ? (
                            <Empty>Aucune échéance à facturer.</Empty>
                        ) : (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground text-left">
                                        <tr>
                                            <th className={th}>Dossier</th>
                                            <th className={th}>Échéance</th>
                                            <th className={th}>Ouverte le</th>
                                            <th className={`${th} text-right`}>Montant</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {instalments.map((i) => (
                                            <tr key={i.id} className="border-t">
                                                <td className={td}>
                                                    <Link href={i.dossier_url} className="text-primary hover:underline">
                                                        {i.dossier_number}
                                                    </Link>
                                                </td>
                                                <td className={td}>n° {i.numero}</td>
                                                <td className={`${td} tabular-nums`}>{i.opens_on ? formatDate(i.opens_on) : '—'}</td>
                                                <td className={`${td} text-right tabular-nums`}>{formatCents(i.total_cents)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                )}

                <section className="grid gap-2">
                    <h2 className="font-semibold">Financements OPCO sans dossier relié</h2>
                    {fundings.length === 0 ? (
                        <Empty>Tous les financements OPCO sont reliés.</Empty>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left">
                                    <tr>
                                        <th className={th}>Dossier</th>
                                        <th className={th}>Apprenti</th>
                                        <th className={th}>Employeur</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {fundings.map((f) => (
                                        <tr key={f.funding_id} className="border-t">
                                            <td className={td}>
                                                <Link href={f.dossier_url} className="text-primary hover:underline">
                                                    {f.dossier_number}
                                                </Link>
                                            </td>
                                            <td className={td}>{f.apprentice}</td>
                                            <td className={td}>{f.employer}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="grid gap-2">
                    <h2 className="font-semibold">Dossiers OPCO non reconnus</h2>
                    <p className="text-muted-foreground text-sm">
                        Dossiers lus chez l'OPCO qu'aucun contrat d'Octopus n'a reconnus. Reliez-les depuis le dossier Octopus avec leur numéro et
                        leur numéro DECA.
                    </p>
                    {unknown.length === 0 ? (
                        <Empty>Aucun dossier OPCO non reconnu.</Empty>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left">
                                    <tr>
                                        <th className={th}>OPCO</th>
                                        <th className={th}>N° de dossier</th>
                                        <th className={th}>N° DECA</th>
                                        <th className={th}>État</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {unknown.map((u) => (
                                        <tr key={u.id} className="border-t">
                                            <td className={td}>{u.connector}</td>
                                            <td className={`${td} tabular-nums`}>{u.numero_externe ?? '—'}</td>
                                            <td className={`${td} tabular-nums`}>{u.numero_deca ?? '—'}</td>
                                            <td className={td}>{u.etat_label}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
