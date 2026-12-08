import InputError from '@/components/input-error';
import { textareaClass, WEEKS, type Weeks } from '@/components/sessions/booklet-types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

/** Who signs a company page, in signing order (the legal representative only for a minor apprentice). */
export type CompanySigner = 'trainee' | 'legal' | 'tutor';

export interface CompanySignState {
    status: 'none' | 'sent' | 'signed' | 'paper';
    at: string | null;
    name: string | null;
}

export interface CompanyLink {
    email: string | null;
    sent_at: string | null;
    expires_on: string;
    email_status: string;
    open: boolean;
}

export interface CompanyMonth {
    month: string;
    label: string;
    /** A finished month whose page is not visaed yet. */
    to_visa: boolean;
    /** False: a typed page kept out of a shortened contract (read only, only its visa). */
    in_contract: boolean;
    /** The apprentice is a minor on the last day of the month: his legal representative signs too. */
    legal_required: boolean;
    page: {
        entries: Weeks;
        observations: Weeks;
        trainee: CompanySignState;
        legal: CompanySignState;
        tutor: CompanySignState;
        visa: { by: string | null; at: string } | null;
    };
    links: Record<CompanySigner, CompanyLink | null>;
}

/** The « Entreprise » part of the follow-up booklet (apprenticeship booklet). */
export interface CompanyPart {
    header: {
        apprentice: string;
        apprentice_email: boolean;
        tutor: string | null;
        tutor_email: boolean;
        legal: string | null;
        legal_email: boolean;
        employer: string | null;
    };
    /** The apprentice of the contract: links, visa, « signé sur papier » (false: pages kept, read only). */
    editable: boolean;
    months: CompanyMonth[];
    pdf_url: string | null;
}

const SIGNERS: { key: CompanySigner; who: string; to: string; label: string }[] = [
    { key: 'trainee', who: "l'apprenti", to: "à l'apprenti", label: 'Apprenti' },
    { key: 'legal', who: 'le représentant légal', to: 'au représentant légal', label: 'Représentant légal' },
    { key: 'tutor', who: 'le tuteur', to: 'au tuteur', label: 'Tuteur' },
];

const done = (s: CompanySignState) => s.status === 'signed' || s.status === 'paper';

function signLabel(s: CompanySignState): string {
    switch (s.status) {
        case 'signed':
            return s.name ? `signé en ligne par ${s.name} le ${s.at}` : `signé en ligne le ${s.at}`;
        case 'paper':
            return 'signé sur papier';
        case 'sent':
            return 'lien envoyé, en attente';
        default:
            return 'à envoyer';
    }
}

/** Why a link cannot go (no e-mail, no tutor in the contract, the apprentice first), or null. */
function missing(header: CompanyPart['header'], signer: CompanySigner, m: CompanyMonth): string | null {
    if (signer === 'trainee') return header.apprentice_email ? null : "Ajoutez l'e-mail de l'apprenti sur sa fiche.";
    if (signer === 'legal') {
        if (!header.legal_email) return "Ajoutez l'e-mail du représentant légal dans la candidature.";
        return done(m.page.trainee) ? null : "Son lien part après la signature de l'apprenti.";
    }
    if (!header.tutor) return 'Indiquez le tuteur dans le contrat.';
    return header.tutor_email ? null : "Ajoutez l'e-mail du tuteur sur sa fiche.";
}

/** The tutor's observations, typed by the trainer when the tutor tells them (until the tutor signs or the visa). */
function TutorObservations({ ids, m }: { ids: [string, string]; m: CompanyMonth }) {
    const bag = `company-${m.month}`;
    const errors = ((usePage().props.errors as Record<string, unknown>)[bag] ?? {}) as Record<string, string | undefined>;
    const [open, setOpen] = useState(false);
    const [values, setValues] = useState<Weeks>(m.page.observations);
    const [busy, setBusy] = useState(false);

    if (!open) {
        return (
            <div>
                <Button size="sm" variant="ghost" onClick={() => setOpen(true)}>
                    Saisir les observations du tuteur
                </Button>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            {WEEKS.map((w) => (
                <div key={w.key} className="grid gap-1">
                    <label htmlFor={`company-obs-${m.month}-${w.key}`} className="text-muted-foreground text-xs">
                        Observations du tuteur - {w.label}
                    </label>
                    <textarea
                        id={`company-obs-${m.month}-${w.key}`}
                        rows={2}
                        maxLength={2000}
                        className={textareaClass}
                        value={values[w.key] ?? ''}
                        onChange={(e) => setValues({ ...values, [w.key]: e.target.value })}
                    />
                    <InputError message={errors[`observations.${w.key}`]} />
                </div>
            ))}
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    disabled={busy}
                    onClick={() =>
                        router.put(
                            route('sessions.booklets.company.observations', [...ids, m.month]),
                            { observations: values },
                            { preserveScroll: true, errorBag: bag, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                        )
                    }
                >
                    Enregistrer les observations
                </Button>
                <Button size="sm" variant="ghost" disabled={busy} onClick={() => setOpen(false)}>
                    Fermer
                </Button>
            </div>
        </div>
    );
}

function MonthCard({ ids, m, header, editable }: { ids: [string, string]; m: CompanyMonth; header: CompanyPart['header']; editable: boolean }) {
    const [busy, setBusy] = useState(false);
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const visa = () =>
        m.page.visa
            ? router.delete(route('sessions.booklets.company.unvisa', [...ids, m.month]), options)
            : router.post(route('sessions.booklets.company.visa', [...ids, m.month]), {}, options);
    const send = (signer: CompanySigner) => router.post(route('sessions.booklets.company.send', [...ids, m.month, signer]), {}, options);
    const paper = (signer: CompanySigner, who: string) =>
        window.confirm(`Noter que ${who} a signé ce mois sur le livret papier ?`) &&
        router.post(route('sessions.booklets.company.paper', [...ids, m.month, signer]), {}, options);

    return (
        <section className="flex flex-col gap-3 rounded-md border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-lg font-semibold">{m.label}</h3>
                <div className="flex flex-wrap items-center gap-2">
                    {m.to_visa && <Badge variant="outline">À viser</Badge>}
                    {m.page.visa && (
                        <span className="text-muted-foreground text-xs">
                            Visé par {m.page.visa.by ?? 'un utilisateur'} le {m.page.visa.at}
                        </span>
                    )}
                    {editable && (
                        <Button size="sm" variant={m.page.visa ? 'outline' : 'default'} disabled={busy} onClick={visa}>
                            {m.page.visa ? 'Retirer le visa' : 'Viser'}
                        </Button>
                    )}
                </div>
            </div>
            <div className="grid gap-2 text-sm">
                {WEEKS.map((w) => (
                    <div key={w.key} className="grid gap-1 md:grid-cols-[7rem_1fr_1fr] md:gap-3">
                        <span className="text-muted-foreground">{w.label}</span>
                        <p className="whitespace-pre-line">
                            {m.page.entries[w.key] ?? <span className="text-muted-foreground">Apprenti : rien de saisi</span>}
                        </p>
                        <p className="whitespace-pre-line">
                            {m.page.observations[w.key] ?? <span className="text-muted-foreground">Tuteur : rien de saisi</span>}
                        </p>
                    </div>
                ))}
            </div>
            {editable && !m.in_contract && (
                <p className="text-muted-foreground text-xs">Mois hors du contrat : lecture seule, seul le visa reste possible.</p>
            )}
            {editable && m.in_contract && !m.page.visa && !done(m.page.tutor) && <TutorObservations key={m.month} ids={ids} m={m} />}
            <div className="flex flex-col gap-2 border-t pt-3">
                {SIGNERS.filter((s) => s.key !== 'legal' || m.legal_required || m.page.legal.status !== 'none').map((s) => {
                    const state = m.page[s.key];
                    const link = m.links[s.key];
                    const why = missing(header, s.key, m);
                    return (
                        <div key={s.key} className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="font-medium">{s.label}</span>
                            <span className="text-muted-foreground">- {signLabel(state)}</span>
                            {link?.open && !done(state) && (
                                <span className="text-muted-foreground text-xs">
                                    {link.email_status === 'failed'
                                        ? `(échec de l'envoi à ${link.email})`
                                        : `(envoyé${link.sent_at ? ` le ${link.sent_at}` : ''} à ${link.email}, valable jusqu'au ${link.expires_on})`}
                                </span>
                            )}
                            {editable && m.in_contract && !done(state) && (
                                <span className="flex flex-wrap gap-2">
                                    {why ? (
                                        <span className="text-muted-foreground text-xs">{why}</span>
                                    ) : (
                                        <Button size="sm" disabled={busy} onClick={() => send(s.key)}>
                                            {link?.open ? `Renvoyer ${s.to}` : `Envoyer ${s.to}`}
                                        </Button>
                                    )}
                                    <Button size="sm" variant="outline" disabled={busy} onClick={() => paper(s.key, s.who)}>
                                        Signé sur papier
                                    </Button>
                                </span>
                            )}
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

/** The company months, most recent first: what the apprentice and the tutor typed, their signatures and links, the visa. */
export function CompanyMonths({ ids, company }: { ids: [string, string]; company: CompanyPart }) {
    const { header } = company;

    return (
        <div className="flex flex-col gap-3">
            {company.editable && (
                <p className="text-muted-foreground text-sm">
                    {[header.employer, header.tutor ? `tuteur : ${header.tutor}` : 'tuteur à indiquer dans le contrat'].filter(Boolean).join(' - ')}
                </p>
            )}
            {!company.editable && (
                <p className="text-muted-foreground text-sm">
                    Ce livret n'a plus de contrat d'alternance : les pages déjà saisies restent consultables, en lecture seule.
                </p>
            )}
            {company.months.length === 0 ? (
                <p className="text-muted-foreground text-sm">Le contrat n'a pas encore commencé.</p>
            ) : (
                company.months.map((m) => (
                    <MonthCard
                        key={`${m.month}-${m.page.visa?.at ?? ''}-${m.page.tutor.status}-${m.page.legal.status}`}
                        ids={ids}
                        m={m}
                        header={header}
                        editable={company.editable}
                    />
                ))
            )}
        </div>
    );
}
