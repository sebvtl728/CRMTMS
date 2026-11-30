<?php

namespace App\Modules\Sessions\Gdpr;

use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Sessions\Booklets\CentreImport;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use Illuminate\Support\Facades\Storage;

/**
 * Merge of two people (in the merge transaction): the booklet pages and
 * marks of the absorbed person go to the kept one. A centre page both have
 * for a month is merged by CentreImport's rules (no week or visa lost, the
 * best signature stays); another page both have keeps the kept person's.
 * A mark both have: the kept person's wins. The absorbed rows are deleted,
 * and so are their drawings once no page refers to them.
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
            $clash = FollowUpPage::query()->where('person_id', $keepId)->where('dossier_id', $page->dossier_id)->where('part', $page->part)
                ->where(fn ($q) => $page->month === null ? $q->whereNull('month') : $q->where('month', $page->month->toDateString()))
                ->where(fn ($q) => $page->placement_period_id === null ? $q->whereNull('placement_period_id') : $q->where('placement_period_id', $page->placement_period_id))
                ->exists();
            if (! $clash) {
                $page->forceFill(['person_id' => $keepId])->save();

                continue;
            }
            if ($page->part === FollowUpPage::CENTRE) {
                $row = array_intersect_key($page->getAttributes(), array_flip(CentreImport::PAGE_FIELDS));
                foreach (['entries', 'observations'] as $json) {
                    $row[$json] = $page->{$json};
                }
                CentreImport::run($page->dossier_id, $keepId, [[
                    ...$row, 'month' => $page->month->toDateString(), 'created_at' => $page->created_at, 'updated_at' => $page->updated_at,
                ]], []);
            }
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

        $paths = array_values(array_unique(array_filter($paths)));
        $used = FollowUpPage::query()->where(fn ($q) => $q->whereIn('trainee_signature_path', $paths)->orWhereIn('tutor_signature_path', $paths))
            ->get(['trainee_signature_path', 'tutor_signature_path']);
        $stay = $used->pluck('trainee_signature_path')->merge($used->pluck('tutor_signature_path'))->all();
        $gone = array_values(array_diff($paths, $stay));
        if ($gone !== []) {
            Storage::disk(TenantStorage::DISK)->delete($gone);
        }
    }
}
