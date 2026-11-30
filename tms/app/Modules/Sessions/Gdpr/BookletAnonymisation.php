<?php

namespace App\Modules\Sessions\Gdpr;

use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Public\FollowUpBooklets;

/**
 * RGPD of the follow-up booklet (Crm\Public\FicheLinks). A person
 * anonymised: on all her pages, what she (or the trainer) typed, the frozen
 * names, addresses and browsers of the signatures and the drawings go; the
 * months, the dates of signature, the paper flags, the visas and the
 * A / ECA / NA marks stay (no personal data). The links of her pages and
 * those sent to her (a tutor) lose their frozen address and name and close;
 * a tutor anonymised also loses his name, address, browser and drawing on
 * the pages he signed by link (the trainee's page itself stays). The points
 * of her company visits go (date and trainer stay).
 */
final class BookletAnonymisation
{
    /**
     * @param  list<string>  $personIds
     */
    public static function scrub(array $personIds): void
    {
        $paths = [];
        FollowUpPage::query()->whereIn('person_id', $personIds)->chunkById(200, function ($pages) use (&$paths): void {
            foreach ($pages as $page) {
                $paths[] = $page->trainee_signature_path;
                $paths[] = $page->tutor_signature_path;
            }
        });
        FollowUpPage::query()->whereIn('person_id', $personIds)->toBase()->update([
            'entries' => null, 'observations' => null,
            'trainee_signature_path' => null, 'trainee_signer_name' => null, 'trainee_ip' => null, 'trainee_agent' => null,
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null,
            'updated_at' => now(),
        ]);
        // Links of her pages, and those sent to her as a tutor: address and name gone, closed.
        $linkIds = FollowUpLink::query()->where(fn ($q) => $q->whereIn('person_id', $personIds)
            ->orWhereIn('follow_up_page_id', FollowUpPage::query()->whereIn('person_id', $personIds)->select('id')))->pluck('id')->all();
        foreach (array_chunk($linkIds, 500) as $chunk) {
            FollowUpLink::query()->whereKey($chunk)->toBase()->update(['email' => null, 'signer_name' => null, 'code_hash' => null, 'updated_at' => now()]);
            FollowUpLink::query()->whereKey($chunk)->whereNull('closed_at')->toBase()->update(['closed_at' => now()]);
        }
        // What a tutor left on the pages he signed by link.
        $tutorLinks = FollowUpLink::query()->whereIn('person_id', $personIds)->where('signer', FollowUpLink::TUTOR)->select('id');
        $paths = [...$paths, ...FollowUpPage::query()->whereIn('tutor_link_id', $tutorLinks)->pluck('tutor_signature_path')->all()];
        FollowUpPage::query()->whereIn('tutor_link_id', $tutorLinks)->toBase()->update([
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null, 'updated_at' => now(),
        ]);
        // The points of the company visits of her parcours (deleted ones too); dates and trainer stay.
        FollowUpVisit::withTrashed()->whereIn('person_id', $personIds)->toBase()->update(['points' => null, 'updated_at' => now()]);
        // A drawing the apprenticeship booklet still shows stays until it is wiped there too.
        FollowUpBooklets::deleteUnusedDrawings(array_values(array_filter($paths)));
    }

    /**
     * What the booklets keep of a person, for the RGPD export.
     *
     * @return list<array<string, mixed>>
     */
    public static function export(string $personId): array
    {
        $pages = FollowUpPage::query()->where('person_id', $personId)->get();
        $periods = PlacementPeriod::query()->whereKey($pages->pluck('placement_period_id')->filter()->unique()->values()->all())->pluck('label', 'id');

        return FollowUpPage::query()->where('person_id', $personId)->orderBy('part')->orderBy('month')->orderBy('created_at')->get()
            ->map(fn (FollowUpPage $p): array => [
                'partie' => match ($p->part) {
                    FollowUpPage::CENTRE => 'centre',
                    FollowUpPage::COMPANY => 'entreprise',
                    default => 'stage',
                },
                'mois' => $p->month?->format('Y-m'),
                'stage' => $p->placement_period_id === null ? null : ($periods[$p->placement_period_id] ?? null),
                'travaux_stagiaire' => $p->entries,
                'observations' => $p->observations,
                'signe_par_stagiaire_le' => $p->trainee_signed_at?->toIso8601String(),
                'nom_signature_stagiaire' => $p->trainee_signer_name,
                'signe_sur_papier_stagiaire' => $p->trainee_paper,
                'signe_par_tuteur_le' => $p->tutor_signed_at?->toIso8601String(),
                'nom_signature_tuteur' => $p->tutor_signer_name,
                'signe_sur_papier_tuteur' => $p->tutor_paper,
                'vise_le' => $p->visa_at?->toIso8601String(),
            ])->values()->all();
    }

    /**
     * The company visits of a person's booklets (out of the trash), for the
     * RGPD export.
     *
     * @return list<array{date: string, points: ?string}>
     */
    public static function exportVisits(string $personId): array
    {
        return FollowUpVisit::query()->where('person_id', $personId)->orderBy('visited_on')->orderBy('id')->get()
            ->map(fn (FollowUpVisit $v): array => ['date' => $v->visited_on->toDateString(), 'points' => $v->points])->values()->all();
    }

    /**
     * The links of the booklets sent to a person (trainee or tutor), for
     * the RGPD export: address, dates, never the token or the code.
     *
     * @return list<array<string, mixed>>
     */
    public static function exportLinks(string $personId): array
    {
        return FollowUpLink::query()->where('person_id', $personId)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (FollowUpLink $l): array => [
                'signataire' => $l->signer === FollowUpLink::TUTOR ? 'tuteur' : 'stagiaire',
                'email' => $l->email,
                'nom' => $l->signer_name,
                'cree_le' => $l->created_at?->toIso8601String(),
                'envoye_le' => $l->sent_at?->toIso8601String(),
                'expire_le' => $l->expires_at->toIso8601String(),
                'ferme_le' => $l->closed_at?->toIso8601String(),
            ])->values()->all();
    }
}
