<?php

namespace App\Modules\Sessions\Booklets\Templates;

use Illuminate\Support\HtmlString;

/**
 * The texts of a booklet template: plain text, never HTML. « # Title », list
 * lines « - … », paragraphs separated by a blank line, and fields in braces
 * ({formation}…, BookletKind::fields). Everything typed, the values of the fields included, is
 * escaped here; an unknown field stays as typed.
 */
final class BookletText
{
    /**
     * The fields of the other kind found in a text of $kind: they would print nothing.
     *
     * @return list<string> with their braces
     */
    public static function foreignFields(string $body, BookletKind $kind): array
    {
        $foreign = array_map(fn (string $f) => '{'.$f.'}', array_keys(array_diff_key($kind->other()->fields(), $kind->fields())));

        return array_values(array_filter($foreign, fn (string $f) => str_contains($body, $f)));
    }

    /** @param array<string, ?string> $fields */
    public static function html(string $body, array $fields): HtmlString
    {
        return self::blocksHtml(self::blocks($body, $fields));
    }

    /** @param list<array{kind: string, lines: list<string>}> $blocks */
    public static function blocksHtml(array $blocks): HtmlString
    {
        $html = '';
        foreach ($blocks as $block) {
            $html .= match ($block['kind']) {
                'title' => '<h3>'.e($block['lines'][0]).'</h3>',
                'list' => '<ul>'.implode('', array_map(fn (string $l) => '<li>'.e($l).'</li>', $block['lines'])).'</ul>',
                default => '<p>'.implode('<br>', array_map(e(...), $block['lines'])).'</p>',
            };
        }

        return new HtmlString($html);
    }

    /**
     * The same text for a page of the application (no HTML).
     *
     * @param  array<string, ?string>  $fields
     * @return list<array{kind: 'title'|'list'|'text', lines: list<string>}>
     */
    public static function blocks(string $body, array $fields): array
    {
        // One pass: a value holding braces is never replaced again.
        $replace = [];
        foreach ($fields as $field => $value) {
            $replace['{'.$field.'}'] = (string) $value;
        }
        $blocks = [];
        $open = false;
        foreach (preg_split('/\R/u', $body) ?: [] as $raw) {
            $line = trim($raw);
            if ($line === '') {
                $open = false;

                continue;
            }
            [$kind, $text] = match (true) {
                preg_match('/^#+\s*(.+)$/u', $line, $m) === 1 => ['title', $m[1]],
                preg_match('/^[-•*–]\s+(.+)$/u', $line, $m) === 1 => ['list', $m[1]],
                default => ['text', $line],
            };
            $text = strtr($text, $replace);
            $last = array_key_last($blocks);
            if ($open && $kind !== 'title' && $last !== null && $blocks[$last]['kind'] === $kind) {
                $blocks[$last]['lines'][] = $text;
            } else {
                $blocks[] = ['kind' => $kind, 'lines' => [$text]];
            }
            $open = $kind !== 'title';
        }

        return $blocks;
    }
}
