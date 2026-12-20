import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDay, formatSize } from '@/lib/crm';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

interface SessionsBlockData {
    indicators: { upcoming: number; running: number; ended: number; trainees: number };
    sessions: {
        id: string;
        number: string;
        label: string;
        starts_on: string;
        ends_on: string;
        kind_label: string;
        status: string;
        status_label: string;
        href: string;
    }[];
    can_create: boolean;
    create_href: string;
}

interface TemplatesBlockData {
    rows: { kind: string; name: string; why: string; href: string | null; note: string | null }[];
}

interface Block {
    key: string;
    title: string;
    data: Record<string, unknown>;
}

interface ShowProps {
    training: {
        id: string;
        code: string | null;
        rncp_code: string | null;
        rs_code: string | null;
        centre_hours: string | null;
        company_hours: string | null;
        bpf_objective: string | null;
        nsf: string | null;
        updated_on: string;
        competences_count: number;
        title: string;
        das: string | null;
        duration_hours: string | null;
        duration_days: string | null;
        price_company: string | null;
        price_individual: string | null;
        funding_modes: string[];
        is_active: boolean;
        modalities: string[];
        /** The organisme's own fields (Administration › Champs personnalisés). */
        custom_fields: { label: string; value: string | null }[];
    };
    brochures: { id: string; title: string; original_name: string; size: number; source: 'training' | 'das' }[];
    blocks: Block[];
    can: { manage: boolean; brochures: boolean };
    status?: string | null;
}

const euros = (value: string | null) => (value ? `${value} €` : '-');

function Tile({ label, value }: { label: string; value: number | string }) {
    return (
        <div className="bg-muted rounded-lg p-4">
            <div className="text-2xl font-semibold">{value}</div>
            <div className="text-muted-foreground text-xs">{label}</div>
        </div>
    );
}

function SessionsBlock({ data }: { data: SessionsBlockData }) {
    return (
        <section aria-label="Sessions" className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-xl font-semibold">Sessions</h2>
                {data.can_create && (
                    <Button asChild size="sm">
                        <Link href={data.create_href}>
                            <Plus className="h-4 w-4" />
                            Créer une session
                        </Link>
                    </Button>
                )}
            </div>
            <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
                <Tile label="Sessions à venir" value={data.indicators.upcoming} />
                <Tile label="Sessions en cours" value={data.indicators.running} />
                <Tile label="Terminées sur 12 mois" value={data.indicators.ended} />
                <Tile label="Stagiaires inscrits sur 12 mois" value={data.indicators.trainees} />
            </div>
            {data.sessions.length === 0 ? (
                <p className="text-muted-foreground text-sm">Aucune session à venir, en cours ou terminée sur les 12 derniers mois.</p>
            ) : (
                <ul className="divide-y rounded-xl border text-sm">
                    {data.sessions.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 p-3">
                            <div className="grid gap-0.5">
                                <Link className="text-primary font-semibold hover:underline" href={s.href}>
                                    {s.label}
                                </Link>
                                <span className="text-muted-foreground text-xs">
                                    {s.starts_on === s.ends_on ? formatDate(s.starts_on) : `${formatDate(s.starts_on)} au ${formatDate(s.ends_on)}`} ·{' '}
                                    {s.kind_label}
                                </span>
                            </div>
                            <Badge variant="outline">{s.status_label}</Badge>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export default function TrainingShowPage({ training, brochures, blocks, can }: ShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Catalogue', href: '/catalogue' },
        { title: training.title, href: '#' },
    ];
    const duration = [training.duration_hours && `${training.duration_hours} h`, training.duration_days && `${training.duration_days} j`]
        .filter(Boolean)
        .join(' · ');
    const facts: [string, string][] = [
        ['Code', training.code ?? '-'],
        ['Code RNCP', training.rncp_code ?? '-'],
        ['Code RS', training.rs_code ?? '-'],
        ['Objectif (BPF)', training.bpf_objective ?? '-'],
        ['Spécialité NSF', training.nsf ?? '-'],
        ['Programme mis à jour le', formatDay(training.updated_on)],
        ['Compétences (livret)', training.competences_count > 0 ? `${training.competences_count} compétence(s)` : '-'],
        ['DAS', training.das ?? '-'],
        ['Durée', duration || '-'],
        [
            'Heures en centre / en entreprise',
            training.centre_hours || training.company_hours ? `${training.centre_hours ?? '-'} h / ${training.company_hours ?? '-'} h` : '-',
        ],
        ['Modalité', training.modalities.length > 0 ? training.modalities.join(', ') : '-'],
        ['Tarif entreprise HT', euros(training.price_company)],
        ['Tarif particulier HT', euros(training.price_individual)],
        ['Financements', training.funding_modes.length > 0 ? training.funding_modes.join(', ') : '-'],
        ...training.custom_fields.map((f): [string, string] => [f.label, f.value ?? '-']),
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={training.title} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <Heading title={training.title} />
                        <Badge variant={training.is_active ? 'secondary' : 'outline'}>{training.is_active ? 'Active' : 'Désactivée'}</Badge>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <a href={route('catalogue.programme', training.id)} target="_blank" rel="noopener">
                                Programme (PDF)
                            </a>
                        </Button>
                        {can.manage && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={route('catalogue.edit', training.id)}>Modifier</Link>
                            </Button>
                        )}
                    </div>
                </div>

                <dl className="bg-muted grid gap-x-6 gap-y-3 rounded-lg p-6 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    {facts.map(([label, value], i) => (
                        <div key={i}>
                            <dt className="text-muted-foreground text-xs">{label}</dt>
                            <dd className="whitespace-pre-line">{value}</dd>
                        </div>
                    ))}
                </dl>

                {blocks.map((b) => (b.key === 'sessions' ? <SessionsBlock key={b.key} data={b.data as unknown as SessionsBlockData} /> : null))}

                {blocks.map((b) =>
                    b.key === 'booklet_templates' ? (
                        <section key={b.key} aria-label={b.title} className="grid gap-2 rounded-xl border p-4">
                            <h2 className="text-xl font-semibold">{b.title}</h2>
                            <ul className="grid gap-2 text-sm">
                                {(b.data as unknown as TemplatesBlockData).rows.map((r) => (
                                    <li key={r.kind}>
                                        <span className="text-muted-foreground">{r.kind} : </span>
                                        {r.href ? (
                                            <Link href={r.href} className="text-primary hover:underline">
                                                {r.name}
                                            </Link>
                                        ) : (
                                            r.name
                                        )}
                                        <span className="text-muted-foreground"> · {r.why}</span>
                                        {r.note && <span className="text-muted-foreground block text-xs">{r.note}</span>}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ) : null,
                )}

                <section aria-label="Plaquettes" className="grid gap-2 rounded-xl border p-4">
                    <h2 className="text-xl font-semibold">Plaquettes ({brochures.length})</h2>
                    {brochures.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Aucune plaquette rattachée à cette formation ni à son DAS.</p>
                    ) : (
                        <ul className="grid gap-1 text-sm">
                            {brochures.map((b) => (
                                <li key={b.id} className="flex flex-wrap items-center gap-2">
                                    {can.brochures ? (
                                        <a className="underline" href={route('catalogue.brochures.download', b.id)}>
                                            {b.title}
                                        </a>
                                    ) : (
                                        <span>{b.title}</span>
                                    )}
                                    <span className="text-muted-foreground">
                                        {b.original_name} · {formatSize(b.size)} · {b.source === 'das' ? 'via le DAS' : 'rattachée à la formation'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
