<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Permissions;

/**
 * « Livret » block of the training page (Catalogue\TrainingBlocks): one card
 * per kind, the booklet that serves and why, and to whom sets the booklets
 * (admissions.settings) the choices, the copy and the switch of the trainees
 * out of alternance. Null to whom neither sets nor follows the booklets.
 */
final class TrainingTemplatesBlock
{
    /** The right that sets the booklets (routes/sessions.php). */
    private const EDIT = 'admissions.settings';

    /** @return array{title: string, data: array<string, mixed>}|null */
    public static function for(string $trainingId, User $viewer): ?array
    {
        $edits = $viewer->can(self::EDIT);
        if (! $edits && ! $viewer->can(Permissions::BOOKLETS_MANAGE)) {
            return null;
        }
        $training = app(Trainings::class)->find($trainingId);
        if ($training === null) {
            return null;
        }
        $templates = app(BookletTemplates::class);
        $options = $edits ? BookletTemplate::query()->where('is_default', false)->whereNull('archived_at')
            ->orderBy('name')->orderBy('id')->get(['id', 'kind', 'name']) : collect();
        $own = BookletTemplateTraining::query()->where('training_id', $trainingId)->pluck('template_id', 'kind');

        $cards = array_map(function (BookletKind $kind) use ($templates, $trainingId, $training, $edits, $options, $own): array {
            ['template' => $template, 'why' => $why] = $templates->resolve([$trainingId], $kind)[$trainingId];

            return [
                'kind' => $kind->value,
                'label' => $kind === BookletKind::Alternance ? 'Alternants (contrat d\'alternance)' : 'Autres stagiaires',
                'name' => $template->name,
                'why' => match ($why) {
                    'training' => 'Choisi pour cette formation',
                    'das' => 'Choisi pour le DAS '.($training->das_label ?? ''),
                    default => 'Livret par défaut',
                },
                'chosen' => $own[$kind->value] ?? null,
                // The trainees out of alternance have one only when the training says so.
                'enabled' => $kind === BookletKind::Centre ? $training->followUpBooklet : null,
                'options' => $options->filter(fn (BookletTemplate $t) => $t->kind === $kind)->map(fn (BookletTemplate $t) => ['id' => $t->id, 'name' => $t->name])->values()->all(),
                'preview_href' => $edits ? route('sessions.booklet-templates.preview', $template->id, false) : null,
                'edit_href' => $edits ? route('sessions.booklet-templates.edit', $template->id, false) : null,
            ];
        }, BookletKind::cases());

        return ['title' => 'Livret', 'data' => [
            'can_edit' => $edits,
            'cards' => $cards,
            'urls' => [
                'choose' => route('sessions.booklet-templates.training.choose', $trainingId, false),
                'personalise' => route('sessions.booklet-templates.training.personalise', $trainingId, false),
                'others' => route('sessions.booklet-templates.training.others', $trainingId, false),
            ],
        ]];
    }
}
