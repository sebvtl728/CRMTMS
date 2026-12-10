<?php

namespace App\Modules\Admissions\OnlineTests;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Assistant\PdfText;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Admissions › Tests en ligne (catalogue.manage, as the library). */
class OnlineTestController extends Controller
{
    public function __construct(private readonly OnlineTests $tests) {}

    public function index(Request $request): Response
    {
        $tests = OnlineTest::query()->orderBy('title')->orderBy('id')->get();
        $versions = OnlineTestVersion::query()->whereIn('id', $tests->pluck('current_version_id')->filter())->get()->keyBy('id');

        return Inertia::render('admissions/online-tests/index', [
            'tests' => $tests->map(fn (OnlineTest $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'published_version' => $versions->get($t->current_version_id)?->number,
                'import_status' => $t->import_status,
                'total_points' => $versions->get($t->current_version_id)?->total_points,
                'time_limit_minutes' => $t->time_limit_minutes,
                'updated_at' => $t->updated_at?->toIso8601String(),
            ])->values()->all(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $test = $this->tests->create($request->only(['title']), self::user($request));

        return redirect("/admissions/online-tests/{$test->id}/edit")->with('status', 'Test créé : ajoutez ses sections et ses questions.');
    }

    public function fromPdf(Request $request, OnlineTestFromPdf $import): RedirectResponse
    {
        $request->validate(['file' => PdfText::rules()], PdfText::messages());
        $file = $request->file('file');
        assert($file instanceof UploadedFile);
        $test = $import->start($file, self::user($request));

        return redirect("/admissions/online-tests/{$test->id}/edit")
            ->with('status', 'Import du PDF en cours : le brouillon apparaît ici dans quelques minutes.');
    }

    public function edit(Request $request, string $test): Response
    {
        $model = self::find($test);
        $version = $model->current_version_id !== null ? OnlineTestVersion::query()->find($model->current_version_id) : null;

        return Inertia::render('admissions/online-tests/edit', [
            'test' => [
                'id' => $model->id,
                'title' => $model->title,
                'time_limit_minutes' => $model->time_limit_minutes,
                'das_ids' => DB::table('online_test_das')->where('online_test_id', $model->id)->pluck('das_id')->map(fn ($id) => (string) $id)->all(),
                'training_ids' => DB::table('online_test_trainings')->where('online_test_id', $model->id)->pluck('training_id')->map(fn ($id) => (string) $id)->all(),
                'content' => $model->draft_content,
                'published_version' => $version?->number,
                'import_status' => $model->import_status,
                'import_error' => $model->import_error,
                'published_at' => $version?->created_at?->toIso8601String(),
            ],
            'versions' => $this->tests->versions($model),
            'can' => ['restore' => self::user($request)->can('catalogue.manage')],
            'options' => [
                'das' => ReferenceItem::options(ReferenceList::Das)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all(),
                'training_options' => array_map(fn ($t) => ['value' => $t->id, 'label' => $t->title], app(Trainings::class)->options()),
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request, string $test): JsonResponse
    {
        $this->tests->update(self::find($test), $request->only(['title', 'time_limit_minutes', 'das_ids', 'training_ids', 'content']), self::user($request));

        return response()->json(['status' => 'Brouillon enregistré.']);
    }

    public function publish(Request $request, string $test): RedirectResponse
    {
        $version = $this->tests->publish(self::find($test), self::user($request));

        return back()->with('status', "Test publié (version {$version->number}).");
    }

    /** An older version, read only (with its right answers: staff only). */
    public function version(string $test, string $version): Response
    {
        $model = self::find($test);
        $v = self::findVersion($model, $version);

        return Inertia::render('admissions/online-tests/version', [
            'test' => ['id' => $model->id, 'title' => $model->title],
            'version' => [
                'id' => $v->id,
                'number' => $v->number,
                'published_at' => $v->created_at?->toIso8601String(),
                'time_limit_minutes' => $v->time_limit_minutes,
                'total_points' => $v->total_points,
                'content' => $v->content,
                'current' => $v->id === $model->current_version_id,
            ],
        ]);
    }

    public function restore(Request $request, string $test, string $version): RedirectResponse
    {
        $model = self::find($test);
        $from = self::findVersion($model, $version);
        $new = $this->tests->restore($model, $from, self::user($request));

        return redirect("/admissions/online-tests/{$model->id}/edit")
            ->with('status', "Version {$from->number} rétablie : elle est publiée en version {$new->number}.");
    }

    public function destroy(string $test): RedirectResponse
    {
        $this->tests->trash(self::find($test));

        return redirect('/admissions/online-tests')->with('status', 'Test mis à la corbeille.');
    }

    private static function find(string $id): OnlineTest
    {
        abort_unless(Str::isUuid($id), 404);

        return OnlineTest::query()->findOrFail($id);
    }

    private static function findVersion(OnlineTest $test, string $id): OnlineTestVersion
    {
        abort_unless(Str::isUuid($id), 404);

        return OnlineTestVersion::query()->where('online_test_id', $test->id)->findOrFail($id);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
