<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Formation › Livrets des formations (admissions.settings). */
final class BookletTemplateController extends Controller
{
    public function __construct(private readonly BookletTemplates $templates, private readonly Trainings $trainings) {}

    public function index(): Response
    {
        foreach (BookletKind::cases() as $kind) {
            $this->templates->default($kind);
        }
        $templates = BookletTemplate::query()->orderByDesc('is_default')->orderBy('name')->orderBy('id')->get();
        $links = BookletTemplateTraining::query()->get(['template_id', 'training_id']);
        $titles = $this->trainings->findMany($links->pluck('training_id')->unique()->values()->all());
        $dasLinks = BookletTemplateDas::query()->get(['template_id', 'das_id']);
        $das = ReferenceItem::query()->whereKey($dasLinks->pluck('das_id')->unique()->all())->pluck('label', 'id');

        return Inertia::render('sessions/booklet-templates/index', [
            'kinds' => self::kinds(),
            'templates' => $templates->map(fn (BookletTemplate $t) => [
                'id' => $t->id,
                'kind' => $t->kind->value,
                'name' => $t->name,
                'is_default' => $t->is_default,
                'archived' => $t->archived_at !== null,
                'parts_count' => count(array_filter($t->parts, fn (array $p) => $p['enabled'])),
                'das' => $dasLinks->where('template_id', $t->id)->map(fn (BookletTemplateDas $l) => $das[$l->das_id] ?? null)->filter()->sort()->values()->all(),
                'formations' => $links->where('template_id', $t->id)->map(fn (BookletTemplateTraining $l) => ($titles[$l->training_id] ?? null)?->title)
                    ->filter()->sort()->values()->all(),
            ])->all(),
            'by_das' => TrainingBookletsOverview::byDas(),
        ]);
    }

    /** The kind first (?type=), then the template. */
    public function create(Request $request): Response
    {
        $type = $request->query('type');
        $kind = is_string($type) ? BookletKind::tryFrom($type) : null;

        return $kind === null ? Inertia::render('sessions/booklet-templates/create', ['kinds' => self::kinds()]) : $this->form(null, $kind);
    }

    public function edit(string $template): Response
    {
        $found = $this->find($template);

        return $this->form($found, $found->kind);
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
        $kind = $request->input('kind');
        ['template' => $copy, 'removed' => $removed] = $this->templates->duplicate($this->find($template), $this->user($request), is_string($kind) ? BookletKind::tryFrom($kind) : null);

        return redirect()->route('sessions.booklet-templates.edit', $copy->id)->with('status', 'Modèle copié : renommez-le et choisissez à qui il sert.'
            .($removed === [] ? '' : ' Retiré, car sans objet pour ce type de livret : '.implode(', ', $removed).'.'));
    }

    public function archive(string $template): RedirectResponse
    {
        $this->templates->archive($this->find($template));

        return back()->with('status', 'Modèle archivé : il ne sert plus à ses formations ni à ses DAS.');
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

    private function form(?BookletTemplate $template, BookletKind $kind): Response
    {
        $linked = $template === null ? [] : $this->templates->trainingIds($template);
        // A training deleted since is no longer sent: it could not be unticked, and the save would refuse it.
        $known = $this->trainings->findMany($linked);
        $linked = array_values(array_filter($linked, fn (string $id) => isset($known[$id])));
        // The template each training or DAS would leave (an archived one serves nobody).
        $others = BookletTemplate::query()->where('kind', $kind)->whereNull('archived_at')->when($template !== null, fn ($q) => $q->whereKeyNot($template?->id))->pluck('name', 'id');
        $usedBy = fn (string $model, string $column) => $model::query()->whereIn('template_id', $others->keys())->get()
            ->mapWithKeys(fn ($l) => [$l->{$column} => $others[$l->template_id]]);
        $byTraining = $usedBy(BookletTemplateTraining::class, 'training_id');
        $byDas = $usedBy(BookletTemplateDas::class, 'das_id');

        $options = array_map(fn (TrainingData $t) => ['id' => $t->id, 'title' => $t->title, 'das_id' => $t->das_id, 'used_by' => $byTraining[$t->id] ?? null], $this->trainings->options());
        // A training linked then archived stays ticked and shown.
        foreach (array_diff_key($known, array_flip(array_column($options, 'id'))) as $id => $training) {
            $options[] = ['id' => $id, 'title' => $training->title.' (archivée)', 'das_id' => $training->das_id, 'used_by' => null];
        }
        $dasIds = $template === null ? [] : $this->templates->dasIds($template);
        $das = ReferenceItem::query()->where('list', ReferenceList::Das)->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $dasIds))
            ->orderBy('position')->orderBy('label')->get()
            ->map(fn (ReferenceItem $i) => ['id' => $i->id, 'title' => $i->label.($i->is_active ? '' : ' (désactivé)'), 'used_by' => $byDas[$i->id] ?? null]);
        $source = $template ?? new BookletTemplate(['name' => '', 'team' => [], 'logos' => [], 'parts' => TemplateParts::defaults($kind), 'is_default' => false]);

        return Inertia::render('sessions/booklet-templates/edit', [
            'template' => [
                'id' => $template?->id,
                ...$source->only(['name', 'cover_title', 'director_note', 'team', 'parts', 'is_default']),
                'kind' => $kind->value,
                'logos' => array_column($source->logos, 'file'),
                'archived' => $source->archived_at !== null,
                'training_ids' => $linked,
                'das_ids' => $dasIds,
            ],
            'kind_label' => $kind->label(),
            'cover_default' => $kind->coverTitle(),
            'training_options' => $options,
            'das_options' => $das->values()->all(),
            'filled_parts' => $kind->filled(),
            'filled_descriptions' => $kind->filledDescriptions(),
            'signers' => collect($kind->signers())->map(fn (string $label, string $key) => ['value' => $key, 'label' => $key === 'legal' ? $label.' (mineur)' : $label])->values()->all(),
            'fields' => $kind->fields(),
        ]);
    }

    /** @return list<array{value: string, label: string, description: string}> */
    private static function kinds(): array
    {
        return array_map(fn (BookletKind $k) => ['value' => $k->value, 'label' => $k->label(), 'description' => $k->description()], BookletKind::cases());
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
