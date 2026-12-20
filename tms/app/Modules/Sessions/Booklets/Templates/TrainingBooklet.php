<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The booklet of a training, set from the training (« Livret » block):
 * which template serves each kind, a copy of its own, and whether the
 * trainees out of alternance have one (the box « Livret de suivi » of the
 * Catalogue). The rule stays BookletTemplates::resolve: the training, then
 * its DAS, then the default.
 */
final class TrainingBooklet
{
    public function __construct(private readonly BookletTemplates $templates, private readonly Trainings $trainings) {}

    /** The active training (out of the trash), or 404. */
    public function training(string $id): TrainingData
    {
        $training = $this->trainings->find($id);

        return $training !== null && $training->is_active ? $training : abort(404);
    }

    /**
     * Gives $templateId to the training for this kind; null takes its choice
     * back (that of its DAS, or the default one, serves again).
     *
     * @throws ValidationException
     */
    public function choose(string $trainingId, BookletKind $kind, ?string $templateId): void
    {
        $training = $this->training($trainingId);
        DB::transaction(function () use ($training, $kind, $templateId): void {
            if ($templateId === null) {
                BookletTemplateTraining::query()->where('training_id', $training->id)->where('kind', $kind)->get()->each->delete();

                return;
            }
            $template = BookletTemplate::query()->whereKey($templateId)->where('kind', $kind)->where('is_default', false)
                ->whereNull('archived_at')->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['template_id' => 'Choisissez un livret en service de ce type.']);
            BookletTemplateTraining::query()->updateOrCreate(['training_id' => $training->id, 'kind' => $kind], ['template_id' => $template->id]);
        });
    }

    /** A copy of the template that serves, named after the training and given to it alone. */
    public function personalise(string $trainingId, BookletKind $kind, User $by): BookletTemplate
    {
        $training = $this->training($trainingId);

        return DB::transaction(function () use ($training, $kind, $by): BookletTemplate {
            $copy = $this->templates->duplicate($this->templates->forTraining($training->id, $kind), $by)['template'];
            $copy->update(['name' => mb_substr($training->title, 0, 150)]);
            BookletTemplateTraining::query()->updateOrCreate(['training_id' => $training->id, 'kind' => $kind], ['template_id' => $copy->id]);

            return $copy;
        });
    }

    /** Whether the trainees out of alternance have a booklet (the box of the training). */
    public function setOthers(string $trainingId, bool $on): void
    {
        $this->trainings->setFollowUpBooklet($this->training($trainingId)->id, $on) || abort(404);
    }
}
