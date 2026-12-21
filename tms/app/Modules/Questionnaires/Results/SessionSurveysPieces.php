<?php

namespace App\Modules\Questionnaires\Results;

use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\Users\User;
use App\Modules\Questionnaires\Settings\ColdDelay;
use App\Modules\Questionnaires\Surveys\SurveyCampaign;
use App\Modules\Questionnaires\Surveys\SurveyInvitation;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Public\SessionLookup;
use App\Modules\Sessions\Public\Surveys;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The satisfaction questionnaires of a session in its archive
 * (Sessions\Public\ArchivePieces): the results of each one, without a name.
 */
final class SessionSurveysPieces
{
    private const FAMILY = ['surveys', 'Questionnaires de satisfaction', '09-questionnaires', [30, 2]];

    /** @return list<ArchiveFamily> */
    public static function for(string $sessionId, User $viewer): array
    {
        $session = Surveys::session($sessionId);
        if ($session === null || ! Surveys::allows($viewer, $sessionId, false)) {
            return [ArchiveFamily::hidden(...self::FAMILY)];
        }
        $campaigns = SurveyCampaign::query()->where('training_session_id', $sessionId)
            ->orderByRaw("case kind when 'hot' then 0 else 1 end")->orderBy('audience', 'desc')->get();
        $answered = SurveyInvitation::query()->whereIn('campaign_id', $campaigns->pluck('id'))->whereNotNull('answered_at')
            ->groupBy('campaign_id')->selectRaw('campaign_id, count(*) as n')->pluck('n', 'campaign_id');
        $of = fn (string $kind): int => (int) ($answered[$campaigns->first(fn (SurveyCampaign $c) => $c->kind === $kind && $c->audience === SurveyCampaign::TRAINEE)->id ?? ''] ?? 0);

        $hasTrainees = Surveys::trainees($sessionId) !== [];
        $coldOn = ColdDelay::months() === 0 ? null : CarbonImmutable::parse($session['ends_on'], 'Europe/Paris')->addMonthsNoOverflow(ColdDelay::months());
        $expected = $hasTrainees ? [SurveyCampaign::HOT => 'à chaud'] : [];
        $later = null;
        if ($hasTrainees && $coldOn !== null) {
            $coldOn->isAfter(CarbonImmutable::now('Europe/Paris')) ? $later = 'À froid prévu le '.$coldOn->format('d/m/Y').'.' : $expected[SurveyCampaign::COLD] = 'à froid';
        }
        $done = array_filter(array_keys($expected), fn (string $kind) => $of($kind) > 0);
        $withAnswers = $campaigns->filter(fn (SurveyCampaign $c) => ($answered[$c->id] ?? 0) > 0)->values();

        return [new ArchiveFamily(...[...self::FAMILY,
            ArchiveFamily::progress(count($done), count($expected)),
            $expected === [] ? 'Aucun stagiaire à interroger.' : Str::ucfirst(implode(' ; ', array_map(
                fn (string $kind, string $label) => $of($kind) === 0 ? "{$label} : aucune réponse" : "{$label} : {$of($kind)} réponse".($of($kind) > 1 ? 's' : ''), array_keys($expected), $expected))).'.'
                .($later === null ? '' : ' '.$later),
            '?etape=stagiaires#questionnaires',
            $withAnswers->isEmpty() ? null : fn (): array => $withAnswers->map(fn (SurveyCampaign $c) => ArchiveFile::generated(
                'Résultats '.Str::lcfirst(SessionSurveysBlock::LABELS["{$c->kind}.{$c->audience}"] ?? $c->title).'.pdf', fn (): string => self::pdf($c)))->all(),
        ])];
    }

    /** The results of a questionnaire, without a name. */
    public static function pdf(SurveyCampaign $campaign): string
    {
        $session = SessionLookup::many([$campaign->training_session_id])[$campaign->training_session_id] ?? null;

        return app(PdfRenderer::class)->fromHtml(view('documents.survey-results', [
            'title' => SessionSurveysBlock::LABELS["{$campaign->kind}.{$campaign->audience}"] ?? $campaign->title,
            'session' => $session['label'] ?? 'Session',
            'date' => CarbonImmutable::now('Europe/Paris')->format('d/m/Y'),
            'opened_on' => $campaign->opened_at->setTimezone('Europe/Paris')->format('d/m/Y'),
            'results' => SurveyResults::campaign($campaign),
        ])->render());
    }
}
