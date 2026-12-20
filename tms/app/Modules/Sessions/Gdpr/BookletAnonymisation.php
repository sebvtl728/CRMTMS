<?php

namespace App\Modules\Sessions\Gdpr;

use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\FollowUpVisit;
use App\Modules\Sessions\Booklets\Journal\MonthJournal;
use App\Modules\Sessions\Booklets\Journal\SeanceObservation;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\FollowUpBooklets;

/**
 * RGPD of the follow-up booklet (Crm\Public\FicheLinks). A person
 * anonymised: on all her pages, what she (or the trainer) typed, the frozen
 * names, addresses and browsers of the signatures and the drawings go; the
 * months, the dates of signature, the paper flags, the visas and the
 * A / ECA / NA marks stay (no personal data). The links of her pages and
 * those sent to her (a tutor) lose their frozen address and name and close;
 * a tutor anonymised also loses his name, address, browser and drawing on
 * the pages he signed by link (the trainee's page itself stays). The legal
 * representative of an apprentice is not a person of the CRM: his name,
 * drawing, address and browser go with the apprentice's. The points of her
 * company visits and their signatures on site (names, drawings) go (date,
 * trainer and times of signature stay); a tutor anonymised loses his name
 * and drawing on the visits he signed.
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
                $paths[] = $page->legal_signature_path;
                if ($page->journal !== null) {
                    MonthJournal::anonymise($page);
                    FollowUpPage::query()->whereKey($page->id)->toBase()->update(['journal' => json_encode($page->journal), 'journal_hash' => $page->journal_hash]);
                }
            }
        });
        SeanceObservation::query()->whereIn('person_id', $personIds)->toBase()->delete();
        FollowUpPage::query()->whereIn('person_id', $personIds)->toBase()->update([
            'entries' => null, 'observations' => null,
            'trainee_signature_path' => null, 'trainee_signer_name' => null, 'trainee_ip' => null, 'trainee_agent' => null,
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null,
            'legal_signature_path' => null, 'legal_signer_name' => null, 'legal_ip' => null, 'legal_agent' => null,
            'updated_at' => now(),
        ]);
        // Links of her pages (the legal representative's included: they carry her person_id), and those sent to her as a tutor: address and name gone, closed.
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
        // The points and the signatures on site of the company visits of her parcours (deleted ones too); dates and trainer stay.
        $own = FollowUpVisit::withTrashed()->whereIn('person_id', $personIds);
        $paths = [...$paths, ...(clone $own)->pluck('tutor_signature_path')->all(), ...(clone $own)->pluck('trainee_signature_path')->all()];
        $own->toBase()->update([
            'points' => null, 'tutor_signature_path' => null, 'tutor_signer_name' => null,
            'trainee_signature_path' => null, 'trainee_signer_name' => null, 'updated_at' => now(),
        ]);
        // What a tutor left on the visits he signed.
        $signed = FollowUpVisit::withTrashed()->whereIn('tutor_person_id', $personIds);
        $paths = [...$paths, ...(clone $signed)->pluck('tutor_signature_path')->all()];
        $signed->toBase()->update(['tutor_signature_path' => null, 'tutor_signer_name' => null, 'updated_at' => now()]);
        $paths = [...$paths, ...OpeningAnonymisation::scrub($personIds)];
        // A drawing the apprenticeship booklet still shows stays until it is wiped there too.
        FollowUpBooklets::deleteUnusedDrawings(array_values(array_filter($paths)));
    }

    /**
     * The company part of one parcours (FollowUpBooklets::anonymiseCompanyPart):
     * its pages, their links (trainee, tutor, legal representative) and its
     * visits, as scrub() wipes them for a person.
     */
    public static function scrubCompanyPart(string $dossierId, string $personId): void
    {
        $pages = FollowUpPage::query()->where('dossier_id', $dossierId)->where('person_id', $personId)->where('part', FollowUpPage::COMPANY);
        $paths = [];
        foreach ((clone $pages)->get(['trainee_signature_path', 'tutor_signature_path', 'legal_signature_path']) as $page) {
            $paths = [...$paths, $page->trainee_signature_path, $page->tutor_signature_path, $page->legal_signature_path];
        }
        (clone $pages)->toBase()->update([
            'entries' => null, 'observations' => null,
            'trainee_signature_path' => null, 'trainee_signer_name' => null, 'trainee_ip' => null, 'trainee_agent' => null,
            'tutor_signature_path' => null, 'tutor_signer_name' => null, 'tutor_ip' => null, 'tutor_agent' => null,
            'legal_signature_path' => null, 'legal_signer_name' => null, 'legal_ip' => null, 'legal_agent' => null,
            'updated_at' => now(),
        ]);
        $links = FollowUpLink::query()->whereIn('follow_up_page_id', (clone $pages)->select('id'));
        (clone $links)->toBase()->update(['email' => null, 'signer_name' => null, 'code_hash' => null, 'updated_at' => now()]);
        (clone $links)->whereNull('closed_at')->toBase()->update(['closed_at' => now()]);
        $visits = FollowUpVisit::withTrashed()->where('dossier_id', $dossierId)->where('person_id', $personId);
        $paths = [...$paths, ...(clone $visits)->pluck('tutor_signature_path')->all(), ...(clone $visits)->pluck('trainee_signature_path')->all()];
        $visits->toBase()->update([
            'points' => null, 'tutor_signature_path' => null, 'tutor_signer_name' => null,
            'trainee_signature_path' => null, 'trainee_signer_name' => null, 'updated_at' => now(),
        ]);
        $paths = [...$paths, ...OpeningAnonymisation::scrubParcours($dossierId, $personId)];
        // A drawing the centre page of the month shares stays with it.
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
                // The séances as they were signed or visaed.
                'seances' => array_map(fn (array $r): array => [
                    'date' => $r['date'], 'module' => $r['module'], 'presence' => $r['status'], 'travail' => $r['work'], 'observation' => $r['observation'],
                ], [...($p->journal['signed'] ?? []), ...($p->journal['visa'] ?? [])]),
                'signe_par_stagiaire_le' => $p->trainee_signed_at?->toIso8601String(),
                'nom_signature_stagiaire' => $p->trainee_signer_name,
                'signe_sur_papier_stagiaire' => $p->trainee_paper,
                'signe_par_tuteur_le' => $p->tutor_signed_at?->toIso8601String(),
                'nom_signature_tuteur' => $p->tutor_signer_name,
                'signe_sur_papier_tuteur' => $p->tutor_paper,
                'signe_par_representant_legal_le' => $p->legal_signed_at?->toIso8601String(),
                'nom_signature_representant_legal' => $p->legal_signer_name,
                'signe_sur_papier_representant_legal' => $p->legal_paper,
                'vise_le' => $p->visa_at?->toIso8601String(),
            ])->values()->all();
    }

    /**
     * What the trainers wrote on a person séance by séance, for the RGPD export.
     *
     * @return list<array{date: ?string, observation: string}>
     */
    public static function exportObservations(string $personId): array
    {
        $rows = SeanceObservation::query()->where('person_id', $personId)->get();
        $dates = Seance::withTrashed()->whereIn('id', $rows->pluck('seance_id')->all())->get()->mapWithKeys(fn (Seance $s) => [$s->id => $s->date->toDateString()]);

        return $rows->map(fn (SeanceObservation $o): array => ['date' => $dates[$o->seance_id] ?? null, 'observation' => $o->text])->sortBy('date')->values()->all();
    }

    /**
     * The company visits of a person's booklets (out of the trash), for the
     * RGPD export.
     *
     * @return list<array{date: string, points: ?string, signe_par_tuteur_le: ?string, nom_signature_tuteur: ?string, signe_par_apprenti_le: ?string, nom_signature_apprenti: ?string}>
     */
    public static function exportVisits(string $personId): array
    {
        return FollowUpVisit::query()->where('person_id', $personId)->orderBy('visited_on')->orderBy('id')->get()
            ->map(fn (FollowUpVisit $v): array => [
                'date' => $v->visited_on->toDateString(), 'points' => $v->points,
                'signe_par_tuteur_le' => $v->tutor_signed_at?->toIso8601String(), 'nom_signature_tuteur' => $v->tutor_signer_name,
                'signe_par_apprenti_le' => $v->trainee_signed_at?->toIso8601String(), 'nom_signature_apprenti' => $v->trainee_signer_name,
            ])->values()->all();
    }

    /**
     * The links of the booklets sent to a person (trainee or tutor; the
     * legal representative's of an apprentice carry the apprentice's id), for
     * the RGPD export: address, dates, never the token or the code. The
     * legal representative is a third party: his name and dates only, never
     * his address.
     *
     * @return list<array<string, mixed>>
     */
    public static function exportLinks(string $personId): array
    {
        return FollowUpLink::query()->where('person_id', $personId)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (FollowUpLink $l): array => [
                'signataire' => match ($l->signer) {
                    FollowUpLink::TUTOR => 'tuteur',
                    FollowUpLink::LEGAL => 'representant_legal',
                    default => 'stagiaire',
                },
                ...($l->signer === FollowUpLink::LEGAL ? [] : ['email' => $l->email]),
                'nom' => $l->signer_name,
                'cree_le' => $l->created_at?->toIso8601String(),
                'envoye_le' => $l->sent_at?->toIso8601String(),
                'expire_le' => $l->expires_at->toIso8601String(),
                'ferme_le' => $l->closed_at?->toIso8601String(),
            ])->values()->all();
    }
}
