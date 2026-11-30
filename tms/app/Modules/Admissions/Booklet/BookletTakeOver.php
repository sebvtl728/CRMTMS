<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Automation\AutomationSend;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes the apprenticeship booklets over into the follow-up booklet of
 * Sessions (spec 2026-11-30 § 6, `tms:booklets:migrate`, run at every update
 * and for one candidature when its dossier is created), by the dossier and
 * the person of the candidature:
 * - centre (step 1) and company (step 3) pages — what the apprentice typed
 *   and signed, the tutor's observations and signature, the trainer's
 *   observations and visa — and the marks of both sides of the grid. One
 *   shot per old row: a row taken over gets `taken_over_at` in the same
 *   transaction and is never read again, so a later edit in the follow-up
 *   booklet is never undone. On that first take-over a page already in the
 *   base (two candidatures of the person in the dossier) is merged (the
 *   most recently updated row wins, no text, visa or signature lost);
 * - the links (same id, same token hash: a link sent before the update still
 *   opens and its code still checks), the visits (deleted ones included,
 *   same id) and the automatic sends claimed (under the company page of
 *   their month): skipped when already there, so every run may offer them
 *   again.
 * Nothing else of the old rows is ever written, nor deleted: they stay, read
 * only, until a later version. A candidature without dossier keeps them and
 * is reported at each run until it has one, so is one in the trash (with
 * what is left to take over) until restored; an anonymised one is left out.
 * The trainings of the booklets whose centre part is taken over for the
 * first time get « Livret de suivi », so that their centre part keeps
 * showing; a later run never ticks again what the organisme unticked.
 */
class BookletTakeOver
{
    public function __construct(private readonly Trainings $trainings) {}

    /**
     * @return array{pages: int, marks: int, company_pages: int, company_marks: int, links: int, visits: int, claims: int, ticked: int, without_dossier: list<array{number: string, pages: int, marks: int, company_pages: int, company_marks: int, links: int, visits: int}>, trashed: list<array{number: string, pages: int, marks: int, company_pages: int, company_marks: int, links: int, visits: int}>}
     */
    public function run(): array
    {
        $out = ['pages' => 0, 'marks' => 0, 'company_pages' => 0, 'company_marks' => 0, 'links' => 0, 'visits' => 0, 'claims' => 0, 'ticked' => 0, 'without_dossier' => [], 'trashed' => []];
        $ids = self::pending(BookletMonth::query())->distinct()->pluck('candidature_id')
            ->merge(self::pending(BookletEvaluation::query())->distinct()->pluck('candidature_id'))
            ->merge(BookletLink::query()->distinct()->pluck('candidature_id'))
            ->merge(BookletVisit::withTrashed()->distinct()->pluck('candidature_id'))
            // Claims of the apprenticeship booklet name a candidature (a page id once taken over: not a candidature, left out below).
            ->merge(AutomationSend::query()->whereIn('kind', [AutomationSends::BOOKLET, AutomationSends::BOOKLET_REMINDER])->distinct()->pluck('subject_id'))
            ->unique()->values()->all();

        foreach (array_chunk($ids, 200) as $chunk) {
            // A candidature in the trash is not taken over (its links do not open meanwhile): reported until restored.
            foreach (Candidature::onlyTrashed()->whereIn('id', $chunk)->whereNull('anonymised_at')->orderBy('id')->get() as $candidature) {
                $left = self::leftOver($candidature);
                if (array_sum($left) > 0) {
                    $out['trashed'][] = ['number' => (string) $candidature->number, ...$left];
                }
            }
            // An anonymised candidature is left out: its booklet is wiped already (drawings deleted).
            foreach (Candidature::query()->whereIn('id', $chunk)->whereNull('anonymised_at')->orderBy('id')->get() as $candidature) {
                $done = $this->candidature($candidature);
                if ($done === null) {
                    continue;
                }
                if ($candidature->dossier_id === null) {
                    $out['without_dossier'][] = [
                        'number' => (string) $candidature->number,
                        ...array_intersect_key($done, array_flip(['pages', 'marks', 'company_pages', 'company_marks', 'links', 'visits'])),
                    ];

                    continue;
                }
                foreach (['pages', 'marks', 'company_pages', 'company_marks', 'links', 'visits', 'claims', 'ticked'] as $key) {
                    $out[$key] += $done[$key];
                }
            }
        }

        return $out;
    }

    /**
     * The booklet of one candidature taken over now: the counts of the rows
     * written in the base, `centre` true when old centre rows were pending
     * and `ticked` the trainings that got « Livret de suivi » then; without
     * dossier, the counts of what is left in place,
     * untouched. Null when there is nothing to take over (or the
     * candidature is anonymised).
     *
     * @return array{pages: int, marks: int, company_pages: int, company_marks: int, links: int, visits: int, claims: int, centre: bool, ticked: int}|null
     */
    public function candidature(Candidature $candidature): ?array
    {
        if ($candidature->anonymised_at !== null) {
            return null;
        }
        $months = self::pending(BookletMonth::query()->where('candidature_id', $candidature->id))->orderBy('month')->get();
        $marks = self::pending(BookletEvaluation::query()->where('candidature_id', $candidature->id))->get();
        $links = BookletLink::query()->where('candidature_id', $candidature->id)->orderBy('created_at')->orderBy('id')->get();
        $visits = BookletVisit::withTrashed()->where('candidature_id', $candidature->id)->get();
        $claims = AutomationSend::query()->whereIn('kind', [AutomationSends::BOOKLET, AutomationSends::BOOKLET_REMINDER])
            ->where('subject_id', $candidature->id)->get();
        if ($months->isEmpty() && $marks->isEmpty() && $links->isEmpty() && $visits->isEmpty() && $claims->isEmpty()) {
            return null;
        }
        $centrePages = $months->where('place', BookletMonth::CENTRE)->values();
        $companyPages = $months->where('place', BookletMonth::COMPANY)->values();
        $centreMarks = $marks->where('side', BookletMonth::CENTRE)->values();
        $companyMarks = $marks->where('side', BookletMonth::COMPANY)->values();
        $centre = $centrePages->isNotEmpty() || $centreMarks->isNotEmpty();

        if ($candidature->dossier_id === null) {
            return [
                'pages' => $centrePages->count(), 'marks' => $centreMarks->count(),
                'company_pages' => $companyPages->count(), 'company_marks' => $companyMarks->count(),
                'links' => $links->count(), 'visits' => $visits->count(), 'claims' => $claims->count(), 'centre' => $centre, 'ticked' => 0,
            ];
        }
        $dossierId = (string) $candidature->dossier_id;
        $personId = $candidature->person_id;

        $done = DB::transaction(function () use ($dossierId, $personId, $months, $marks, $centrePages, $companyPages, $centreMarks, $companyMarks, $links, $visits, $claims, $centre): array {
            $centreWritten = $centrePages->isEmpty() && $centreMarks->isEmpty() ? ['pages' => 0, 'marks' => 0]
                : FollowUpBooklets::importCentre($dossierId, $personId, self::pageRows($centrePages), self::markRows($centreMarks));
            // The pages before the links: a link hangs on the company page of its month.
            $companyWritten = $companyPages->isEmpty() && $companyMarks->isEmpty() ? ['pages' => 0, 'marks' => 0]
                : FollowUpBooklets::importCompany($dossierId, $personId, self::pageRows($companyPages), self::markRows($companyMarks));
            $linksWritten = FollowUpBooklets::importLinks($dossierId, $personId, $links->map(fn (BookletLink $l) => [
                'id' => $l->id,
                'month' => $l->month->toDateString(),
                'signer' => $l->signer === BookletLink::APPRENTICE ? 'trainee' : 'tutor',
                'person_id' => $l->person_id,
                'email' => $l->email,
                'signer_name' => $l->signer_name,
                'token_hash' => $l->token_hash,
                'expires_at' => $l->expires_at,
                'sent_at' => $l->sent_at,
                'closed_at' => $l->closed_at,
                'email_status' => (string) $l->email_status,
                'code_hash' => $l->code_hash,
                'code_expires_at' => $l->code_expires_at,
                'code_sent_at' => $l->code_sent_at,
                'code_tries' => (int) $l->code_attempts,
                'created_by' => $l->created_by,
                'created_at' => $l->created_at,
                'updated_at' => $l->updated_at,
            ])->values()->all());
            $visitsWritten = FollowUpBooklets::importVisits($dossierId, $personId, $visits->map(fn (BookletVisit $v) => [
                'id' => $v->id,
                'visited_on' => $v->visited_on->toDateString(),
                'points' => $v->points,
                'trainer_user_id' => $v->trainer_user_id,
                'created_by' => $v->getAttribute('created_by'),
                'updated_by' => $v->getAttribute('updated_by'),
                'created_at' => $v->created_at,
                'updated_at' => $v->updated_at,
                'deleted_at' => $v->deleted_at,
            ])->values()->all());
            $claimsWritten = FollowUpBooklets::importClaims($dossierId, $personId, array_values(array_filter($claims->map(fn (AutomationSend $s) => self::claimRow($s))->all())));

            // Stamped without the models (a row of the old booklet is never saved through them any more), updated_at kept.
            BookletMonth::query()->whereKey($months->modelKeys())->toBase()->update(['taken_over_at' => now()]);
            BookletEvaluation::query()->whereKey($marks->modelKeys())->toBase()->update(['taken_over_at' => now()]);

            return [
                'pages' => $centreWritten['pages'], 'marks' => $centreWritten['marks'],
                'company_pages' => $companyWritten['pages'], 'company_marks' => $companyWritten['marks'],
                'links' => $linksWritten, 'visits' => $visitsWritten, 'claims' => $claimsWritten, 'centre' => $centre,
            ];
        });
        // Same rule wherever the take-over runs (update, dossier creation, compatibility job): its centre part keeps showing.
        $done['ticked'] = ! $centre ? 0 : $this->trainings->enableFollowUpBooklet([
            ...array_filter([$candidature->training_id]), ...FollowUpBooklets::trainingIds($dossierId, $personId),
        ]);

        return $done;
    }

    /**
     * What is left to take over of a candidature (in the trash): pending
     * pages and marks, links and visits not in the follow-up booklet yet.
     *
     * @return array{pages: int, marks: int, company_pages: int, company_marks: int, links: int, visits: int}
     */
    private static function leftOver(Candidature $candidature): array
    {
        $months = self::pending(BookletMonth::query()->where('candidature_id', $candidature->id))->get(['id', 'place']);
        $marks = self::pending(BookletEvaluation::query()->where('candidature_id', $candidature->id))->get(['id', 'side']);
        $links = BookletLink::query()->where('candidature_id', $candidature->id)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $visits = BookletVisit::withTrashed()->where('candidature_id', $candidature->id)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return [
            'pages' => $months->where('place', BookletMonth::CENTRE)->count(),
            'marks' => $marks->where('side', BookletMonth::CENTRE)->count(),
            'company_pages' => $months->where('place', BookletMonth::COMPANY)->count(),
            'company_marks' => $marks->where('side', BookletMonth::COMPANY)->count(),
            'links' => count($links) - count(FollowUpBooklets::takenOverLinkIds($links)),
            'visits' => count($visits) - count(FollowUpBooklets::takenOverVisitIds($visits)),
        ];
    }

    /**
     * @param  Collection<int, BookletMonth>  $pages
     * @return list<array<string, mixed>>
     */
    private static function pageRows($pages): array
    {
        return $pages->map(fn (BookletMonth $m) => [
            'month' => $m->month->toDateString(),
            'entries' => $m->apprentice_entries,
            'observations' => $m->observations,
            'trainee_signed_at' => $m->apprentice_signed_at,
            'trainee_signature_path' => $m->apprentice_signature_path,
            'trainee_signer_name' => $m->apprentice_signer_name,
            'trainee_paper' => $m->apprentice_paper,
            'trainee_ip' => $m->apprentice_ip,
            'trainee_agent' => $m->apprentice_agent,
            'trainee_link_id' => $m->apprentice_link_id,
            'tutor_signed_at' => $m->tutor_signed_at,
            'tutor_signature_path' => $m->tutor_signature_path,
            'tutor_signer_name' => $m->tutor_signer_name,
            'tutor_paper' => $m->tutor_paper,
            'tutor_ip' => $m->tutor_ip,
            'tutor_agent' => $m->tutor_agent,
            'tutor_link_id' => $m->tutor_link_id,
            'visa_by' => $m->visa_by,
            'visa_at' => $m->visa_at,
            'created_by' => $m->getAttribute('created_by'),
            'updated_by' => $m->getAttribute('updated_by'),
            'created_at' => $m->created_at,
            'updated_at' => $m->updated_at,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, BookletEvaluation>  $marks
     * @return list<array{skill_key: string, level: string, updated_by: ?string, created_at: mixed, updated_at: mixed}>
     */
    private static function markRows($marks): array
    {
        return $marks->map(fn (BookletEvaluation $e) => [
            'skill_key' => $e->skill_key,
            'level' => $e->level,
            'updated_by' => $e->updated_by,
            'created_at' => $e->created_at,
            'updated_at' => $e->updated_at,
        ])->values()->all();
    }

    /**
     * A claim of the apprenticeship booklet as the company automation of
     * the follow-up booklet keys it: `booklet` (`AAAA-MM:apprentice`) =>
     * `trainee`; `booklet_reminder` (`AAAA-MM:<signer>:<n>`) =>
     * `<trainee|tutor>:<n>`; null for anything else.
     *
     * @return array{kind: string, month: string, occurrence: string, sent_at: mixed}|null
     */
    private static function claimRow(AutomationSend $send): ?array
    {
        if (preg_match('/^(\d{4}-(?:0[1-9]|1[0-2])):(apprentice|tutor)(?::(\d+))?$/', $send->occurrence, $m) !== 1) {
            return null;
        }
        $signer = $m[2] === BookletLink::APPRENTICE ? 'trainee' : 'tutor';
        $occurrence = match (true) {
            $send->kind === AutomationSends::BOOKLET && $signer === 'trainee' && ($m[3] ?? '') === '' => 'trainee',
            $send->kind === AutomationSends::BOOKLET_REMINDER && ($m[3] ?? '') !== '' => $signer.':'.$m[3],
            default => null,
        };

        return $occurrence === null ? null : ['kind' => $send->kind, 'month' => $m[1].'-01', 'occurrence' => $occurrence, 'sent_at' => $send->sent_at];
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private static function pending(Builder $query): Builder
    {
        return $query->whereNull('taken_over_at');
    }
}
