import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { type BookletMonthRow, type BookletPage, type Signer } from './booklet-types';

/** What the send buttons need of the candidature (apprenticeship booklet page and the « Entreprise » part of the follow-up booklet). */
export interface SendCandidature {
    id: string;
    apprentice_email: string | null;
    tutor: string | null;
    tutor_email: string | null;
}

/** « Envoyer à l'apprenti » / « Envoyer au tuteur » (or « Renvoyer ») for a month, with the state of its link. */
export function SendButtons({ candidature, month }: { candidature: SendCandidature; month: BookletMonthRow }) {
    const company = month.pages.company as BookletPage;
    const send = (signer: Signer) =>
        router.post(route('admissions.booklet.months.send', [candidature.id, month.month, signer]), {}, { preserveScroll: true });
    const button = (signer: Signer, who: string, email: string | null, done: boolean) => {
        if (done) return null;
        const link = month.links[signer];
        if (!email) {
            return (
                <span key={signer} className="text-muted-foreground text-xs">
                    {signer === 'tutor' && !candidature.tutor ? 'Indiquez le tuteur dans le contrat.' : `Ajoutez l'e-mail ${who} sur sa fiche.`}
                </span>
            );
        }
        return (
            <span key={signer} className="flex flex-wrap items-center gap-2">
                <Button size="sm" onClick={() => send(signer)}>
                    {link?.open
                        ? `Renvoyer ${who === "de l'apprenti" ? "à l'apprenti" : 'au tuteur'}`
                        : `Envoyer ${who === "de l'apprenti" ? "à l'apprenti" : 'au tuteur'}`}
                </Button>
                {link?.open && (
                    <span className="text-muted-foreground text-xs">
                        {link.email_status === 'failed'
                            ? `Échec de l'envoi à ${link.email}`
                            : `Envoyé${link.sent_at ? ` le ${link.sent_at}` : ''} à ${link.email}, valable jusqu'au ${link.expires_on}`}
                    </span>
                )}
            </span>
        );
    };
    const isDone = (s: BookletPage['apprentice'] | null) => s?.status === 'signed' || s?.status === 'paper';

    return (
        <>
            {button('apprentice', "de l'apprenti", candidature.apprentice_email, isDone(company.apprentice))}
            {button('tutor', 'du tuteur', candidature.tutor_email, isDone(company.tutor))}
        </>
    );
}
