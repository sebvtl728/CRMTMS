<?php

namespace App\Modules\Core\Guide;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Renders a guide section (Markdown) to safe HTML. No tenant data is involved,
 * so the cache key carries no tenant prefix.
 */
class GuideRenderer
{
    private const CAPTURE = '/\]\(capture:([a-z0-9-]+)\)/';

    /** Part of the cache key: raise it when the rendering changes, the old HTML is then ignored. */
    private const VERSION = 'v2';

    public static function root(): string
    {
        return config('guide.path', resource_path('guide'));
    }

    public function html(GuideSection $section): string
    {
        $path = self::root().'/'.$section->file;
        if (! is_file($path)) {
            throw new RuntimeException("Guide section file not found: {$section->file} (section {$section->key}).");
        }
        // The page prints the section title itself: the file's own « # Titre » first line is dropped.
        $markdown = preg_replace('/\A# [^\n]*\n?/', '', (string) file_get_contents($path)) ?? '';

        return Cache::remember('guide:html:'.self::VERSION.':'.sha1($markdown), now()->addDay(), fn (): string => Str::markdown(
            preg_replace(self::CAPTURE, '](/guide/captures/$1.png)', $markdown) ?? $markdown,
            ['html_input' => 'escape', 'allow_unsafe_links' => false],
        ));
    }

    /**
     * @return list<string>
     */
    public function captures(string $markdown): array
    {
        preg_match_all(self::CAPTURE, $markdown, $matches);

        return array_values(array_unique($matches[1]));
    }
}
