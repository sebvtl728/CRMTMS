<?php

namespace App\Modules\Sessions\Gdpr;

use App\Modules\Core\Automation\AutomationSend;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\Journal\SeanceObservation;
use App\Modules\Sessions\Booklets\PageImport;
use App\Modules\Sessions\Public\FollowUpBooklets;

/**
 * Merge of two people (in the merge transaction): the booklet pages and
 * marks of the absorbed person go to the kept one. A centre or company page
 * both have for a month is merged by PageImport's rules (no week or visa
 * lost, the best signature stays); another page both have keeps the kept
 * person's. The links and automatic sends of a merged page go to the kept
 * page (one open link per signer: the older closes).
 * A mark both have: the kept person's wins. The absorbed rows are deleted,
 * and so are their drawings once no page (of this booklet or of the
 * apprenticeship booklet, FollowUpBooklets::deleteUnusedDrawings) refers to them.
 * The links sent to the absorbed person (trainee or tutor) go to the kept
 * one, so an open tutor's link still opens (the tutor of the placement is
 * repointed by FicheReferences).
 */
final class BookletMerge
{
    public static function merge(string $keepId, string $dropId): void
    {
        $paths = [];
        $pages = FollowUpPage::query()->where('person_id', $dropId)->orderBy('dossier_id')->orderBy('month')->get();
        foreach ($pages as $page) {
            $paths[] = $page->trainee_signature_path;
            $paths[] = $page->tutor_signature_path;
            $paths[] = $page->legal_signature_path;
            $kept = FollowUpPage::query()->where('person_id', $keepId)->where('dossier_id', $page->dossier_id)->where('part', $page->part)
                ->where(fn ($q) => $page->month === null ? $q->whereNull('month') : $q->where('month', $page->month->toDateString()))
                ->where(fn ($q) => $page->placement_period_id === null ? $q->whereNull('placement_period_id') : $q->where('placement_period_id', $page->placement_period_id))
                ->first();
            if ($kept === null) {
                $page->forceFill(['person_id' => $keepId])->save();

                continue;
            }
            if (in_array($page->part, PageImport::PARTS, true)) {
                $row = array_intersect_key($page->getAttributes(), array_flip(PageImport::PAGE_FIELDS));
                foreach (['entries', 'observations', 'journal'] as $json) {
                    $row[$json] = $page->{$json};
                }
                PageImport::run($page->dossier_id, $keepId, $page->part, [[
                    ...$row, 'month' => $page->month->toDateString(), 'created_at' => $page->created_at, 'updated_at' => $page->updated_at,
                ]], []);
            }
            self::moveLinks($page, $kept);
            $page->delete();
        }

        foreach (FollowUpEvaluation::query()->where('person_id', $dropId)->get() as $mark) {
            $clash = FollowUpEvaluation::query()->where('person_id', $keepId)->where('dossier_id', $mark->dossier_id)
                ->where('skill_key', $mark->skill_key)->where('side', $mark->side)
                ->where(fn ($q) => $mark->placement_period_id === null ? $q->whereNull('placement_period_id') : $q->where('placement_period_id', $mark->placement_period_id))
                ->exists();
            if ($clash) {
                $mark->delete();
            } else {
                $mark->forceFill(['person_id' => $keepId])->save();
            }
        }

        // The observations of the séances: both texts are kept when both have one.
        foreach (SeanceObservation::query()->where('person_id', $dropId)->get() as $row) {
            $clash = SeanceObservation::query()->where('person_id', $keepId)->where('dossier_id', $row->dossier_id)->where('seance_id', $row->seance_id)->first();
            if ($clash === null) {
                $row->forceFill(['person_id' => $keepId])->save();

                continue;
            }
            if ($clash->text !== $row->text) {
                $clash->forceFill(['text' => $clash->text."\n".$row->text])->save();
            }
            $row->delete();
        }

        FollowUpLink::query()->where('person_id', $dropId)->toBase()->update(['person_id' => $keepId, 'updated_at' => now()]);

        OpeningAnonymisation::merge($keepId, $dropId);

        FollowUpBooklets::deleteUnusedDrawings($paths);
    }

    /**
     * The links and automatic sends of a page merged into another go with
     * it (never deleted with the page: the signatures taken refer to them,
     * nothing is sent twice); of two open links of a signer, the older one
     * closes.
     */
    private static function moveLinks(FollowUpPage $from, FollowUpPage $to): void
    {
        foreach (FollowUpLink::SIGNERS as $signer) {
            $open = FollowUpLink::query()->whereIn('follow_up_page_id', [$from->id, $to->id])->where('signer', $signer)
                ->whereNull('closed_at')->orderByDesc('created_at')->orderByDesc('id')->get();
            foreach ($open->slice(1) as $older) {
                $older->forceFill(['closed_at' => now(), 'code_hash' => null])->save();
            }
        }
        FollowUpLink::query()->where('follow_up_page_id', $from->id)->toBase()->update(['follow_up_page_id' => $to->id, 'updated_at' => now()]);
        foreach (AutomationSend::query()->where('subject_id', $from->id)->get() as $send) {
            AutomationSends::copy($send->kind, $to->id, $send->occurrence, $send->sent_at);
        }
    }
}
