<?php

namespace App\Modules\Core\Guide;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** « Ma documentation »: the guide sections the signed-in user's rights give access to. */
class GuideController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        assert($user instanceof User);

        return Inertia::render('guide/show', [
            'document' => $this->documentFor(new UserGuideReader($user)),
            'settings' => GuideSettings::get(),
        ]);
    }

    /**
     * @return array{role: ?string, chapters: list<array{title: string, slug: string, sections: list<array{key: string, title: string, scope_note: ?string, html: string}>}>}
     */
    public function documentFor(GuideReader $reader): array
    {
        $renderer = app(GuideRenderer::class);

        return [
            'role' => $reader->roleLabel(),
            'chapters' => array_map(fn (array $chapter): array => [
                'title' => $chapter['chapter'],
                'slug' => Str::slug($chapter['chapter']),
                'sections' => array_map(fn (array $entry): array => [
                    'key' => $entry['section']->key,
                    'title' => $entry['section']->title,
                    'scope_note' => $entry['scope_note'],
                    'html' => $renderer->html($entry['section']),
                ], $chapter['sections']),
            ], UserGuide::for($reader)),
        ];
    }
}
