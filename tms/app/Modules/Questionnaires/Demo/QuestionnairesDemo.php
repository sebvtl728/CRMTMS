<?php

namespace App\Modules\Questionnaires\Demo;

use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Questionnaires\Answering\SurveyAnswers;
use App\Modules\Questionnaires\Campaigns\SurveyLaunch;
use App\Modules\Questionnaires\Surveys\SurveyCampaign;
use App\Modules\Questionnaires\Surveys\SurveyInvitation;

/**
 * The `questionnaires` contributor of the demo data (after `sessions`): the
 * hot questionnaire of the trainees of the inter session (first of
 * `sessions.session_ids`), launched by the admin account from the default
 * template, and answered by two of them (best marks for the first, good ones
 * for the second, a comment each).
 */
final class QuestionnairesDemo
{
    /** @var list<array{mark: int, comment: string}> */
    private const ANSWERS = [
        ['mark' => 5, 'comment' => 'Formateur très clair, exercices concrets.'],
        ['mark' => 4, 'comment' => 'Un peu dense l\'après-midi, mais très utile.'],
    ];

    public static function seed(DemoContext $context): void
    {
        /** @var list<string> $sessions */
        $sessions = $context->has('sessions.session_ids') ? $context->get('sessions.session_ids') : [];
        if ($sessions === []) {
            $context->note('Questionnaires : aucune session, questionnaire non lancé.');

            return;
        }

        $campaign = $context->as('admin', fn () => app(SurveyLaunch::class)->launch($sessions[0], SurveyCampaign::HOT, $context->user('admin')));
        $invitations = $campaign?->invitations()->orderBy('created_at')->orderBy('id')->limit(count(self::ANSWERS))->get() ?? collect();
        foreach ($invitations->values() as $i => $invitation) {
            app(SurveyAnswers::class)->submit($invitation, self::answers($campaign, self::ANSWERS[$i]), SurveyInvitation::VIA_EMAIL);
        }
    }

    /**
     * Answers to the frozen questions of $campaign: $answer's mark to every
     * rating, the first option of every choice, its comment to every text.
     *
     * @param  array{mark: int, comment: string}  $answer
     * @return array<string, int|string>
     */
    private static function answers(SurveyCampaign $campaign, array $answer): array
    {
        $values = [];
        foreach ($campaign->questions as $question) {
            $values[(string) $question['id']] = match ($question['type']) {
                'rating' => $answer['mark'],
                'choice' => (string) ($question['options'][0] ?? ''),
                default => $answer['comment'],
            };
        }

        return $values;
    }
}
