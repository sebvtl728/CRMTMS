<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Formation › Modèles de livret (admissions.settings). */
final class BookletTemplateController extends Controller
{
    public function __construct(private readonly BookletTemplates $templates, private readonly Trainings $trainings) {}

    public function index(): Response
    {
        $default = $this->templates->default();
        $templates = BookletTemplate::query()->orderByDesc('is_default')->orderBy('name')->orderBy('id')->get();
        $links = BookletTemplateTraining::query()->get(['template_id', 'training_id']);
        $titles = $this->trainings->findMany($links->pluck('training_id')->unique()->values()->all());

        return Inertia::render('sessions/booklet-templates/index', [
            'templates' => $templates->map(fn (BookletTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'is_default' => $t->id === $default->id,
                'archived' => $t->archived_at !== null,
                'parts_count' => count(array_filter($t->parts, fn (array $p) => $p['enabled'])),
                'formations' => $links->where('template_id', $t->id)->map(fn (BookletTemplateTraining $l) => ($titles[$l->training_id] ?? null)?->title)
                    ->filter()->sort()->values()->all(),
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(string $template): Response
    {
        return $this->form($this->find($template));
    }

    public function store(Request $request): RedirectResponse
    {
        $saved = $this->templates->save(null, $request->all(), $this->user($request));

        return redirect()->route('sessions.booklet-templates.edit', $saved->id)->with('status', 'Modèle créé.');
    }

    public function update(Request $request, string $template): RedirectResponse
    {
        $this->templates->save($this->find($template), $request->all(), $this->user($request));

        return back()->with('status', 'Modèle enregistré.');
    }

    public function duplicate(Request $request, string $template): RedirectResponse
    {
        $copy = $this->templates->duplicate($this->find($template), $this->user($request));

        return redirect()->route('sessions.booklet-templates.edit', $copy->id)->with('status', 'Modèle dupliqué : renommez-le et choisissez ses formations.');
    }

    public function archive(string $template): RedirectResponse
    {
        $this->templates->archive($this->find($template));

        return back()->with('status', 'Modèle archivé : ses formations utilisent le modèle par défaut.');
    }

    public function restore(string $template): RedirectResponse
    {
        $this->templates->restore($this->find($template));

        return back()->with('status', 'Modèle remis en service.');
    }

    public function preview(string $template, TemplatePreview $preview): HttpResponse
    {
        return self::file($preview->pdf($this->find($template)), 'application/pdf', 'apercu-livret.pdf');
    }

    public function storePdf(Request $request, string $template): RedirectResponse
    {
        $this->templates->addPdf($this->find($template), (string) $request->input('title', ''), $request->file('file'));

        return back()->with('status', 'Document ajouté.');
    }

    public function showPdf(string $template, string $file): HttpResponse
    {
        $part = collect($this->find($template)->parts)->firstWhere('file', $file) ?? abort(404);
        $bytes = BookletTemplates::pdfBytes($part) ?? throw new UserFacingHttpException(404, 'Ce document est introuvable : ajoutez-le de nouveau.');

        return self::file($bytes, 'application/pdf', 'document.pdf');
    }

    public function storeLogo(Request $request, string $template): RedirectResponse
    {
        $this->templates->addLogo($this->find($template), $request->file('logo'));

        return back()->with('status', 'Logo ajouté.');
    }

    public function showLogo(string $template, string $file): HttpResponse
    {
        $logo = collect($this->find($template)->logos)->firstWhere('file', $file) ?? abort(404);

        return self::file(Storage::disk(TenantStorage::DISK)->get(BookletTemplates::logoPath($file)) ?? abort(404), $logo['mime'], 'logo');
    }

    public function destroyLogo(string $template, string $file): RedirectResponse
    {
        $this->templates->removeLogo($this->find($template), $file);

        return back()->with('status', 'Logo retiré.');
    }

    private function form(?BookletTemplate $template): Response
    {
        $linked = $template === null ? [] : $this->templates->trainingIds($template);
        // A training deleted since is no longer sent: it could not be unticked, and the save would refuse it.
        $known = $this->trainings->findMany($linked);
        $linked = array_values(array_filter($linked, fn (string $id) => isset($known[$id])));
        $options = array_map(fn (TrainingData $t) => ['id' => $t->id, 'title' => $t->title], $this->trainings->options());
        // A training linked then archived stays ticked and shown.
        foreach (array_diff_key($known, array_flip(array_column($options, 'id'))) as $id => $training) {
            $options[] = ['id' => $id, 'title' => $training->title.' (archivée)'];
        }
        $source = $template ?? new BookletTemplate(['name' => '', 'team' => [], 'logos' => [], 'parts' => TemplateParts::defaults(), 'is_default' => false]);

        return Inertia::render('sessions/booklet-templates/edit', [
            'template' => [
                'id' => $template?->id,
                ...$source->only(['name', 'cover_title', 'director_note', 'team', 'parts', 'is_default']),
                'logos' => array_column($source->logos, 'file'),
                'archived' => $source->archived_at !== null,
                'training_ids' => $linked,
            ],
            'training_options' => $options,
            'filled_parts' => TemplateParts::FILLED,
            'fields' => BookletText::FIELDS,
        ]);
    }

    private function find(string $id): BookletTemplate
    {
        return BookletTemplate::query()->findOrFail($id);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private static function file(string $bytes, string $mime, string $name): HttpResponse
    {
        return response($bytes, 200, [
            'Content-Type' => $mime, 'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
