<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The « Livret » block of a training: choose, personalise, turn on (admissions.settings). */
final class TrainingBookletController extends Controller
{
    public function __construct(private readonly TrainingBooklet $booklet) {}

    public function choose(Request $request, string $trainingId): RedirectResponse
    {
        $this->booklet->training($trainingId);
        $valid = $request->validate(['kind' => ['required', Rule::enum(BookletKind::class)], 'template_id' => ['nullable', 'uuid']],
            ['template_id.uuid' => 'Choisissez un livret en service de ce type.']);
        $this->booklet->choose($trainingId, BookletKind::from($valid['kind']), $valid['template_id'] ?? null);

        return back()->with('status', ($valid['template_id'] ?? null) === null ? 'La formation reprend le livret de son DAS, ou le livret par défaut.' : 'Livret choisi pour cette formation.');
    }

    public function personalise(Request $request, string $trainingId): RedirectResponse
    {
        $this->booklet->training($trainingId);
        $valid = $request->validate(['kind' => ['required', Rule::enum(BookletKind::class)]]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $copy = $this->booklet->personalise($trainingId, BookletKind::from($valid['kind']), $user);

        return redirect()->route('sessions.booklet-templates.edit', $copy->id)->with('status', 'Livret propre à cette formation : modifiez-le, il ne change pas celui des autres.');
    }

    public function others(Request $request, string $trainingId): RedirectResponse
    {
        $this->booklet->training($trainingId);
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->booklet->setOthers($trainingId, (bool) $on);

        return back()->with('status', $on ? 'Les stagiaires hors alternance de cette formation ont un livret.' : 'Les stagiaires hors alternance de cette formation n\'ont plus de livret. Ce qui a déjà été saisi reste lisible.');
    }
}
