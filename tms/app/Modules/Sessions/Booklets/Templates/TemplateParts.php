<?php

namespace App\Modules\Sessions\Booklets\Templates;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The parts of a booklet template, in the order they are printed (after the
 * cover, always first). Free parts, as many as wanted: « text », « pdf »
 * (an annex inserted as it is) and « commitment » (a text to sign). The
 * others are filled by the application (BookletKind::filled) and appear once at most. « signers »:
 * who approves the part when the booklet is opened (a commitment has one at
 * least).
 *
 * @phpstan-type Part array{id: string, type: string, title: string, enabled: bool, body?: string, file?: string, size?: int, sha256?: ?string, signers?: list<string>}
 */
final class TemplateParts
{
    public const TEXT = 'text';

    public const PDF = 'pdf';

    public const COMMITMENT = 'commitment';

    public const FREE = [self::TEXT, self::PDF, self::COMMITMENT];

    public const MAX_PARTS = 60;

    public const MAX_BODY = 60000;

    /** @return list<Part> */
    public static function defaults(BookletKind $kind = BookletKind::Alternance): array
    {
        $filled = $kind->filled();

        return array_map(fn (string $type, string $title) => ['id' => (string) Str::uuid7(), 'type' => $type, 'title' => $title, 'enabled' => true],
            array_keys($filled), array_values($filled));
    }

    /**
     * The parts cleaned, in their order; $files: the files already uploaded
     * for this template (id => part), whose size and hash are never read
     * from the request.
     *
     * @param  array<string, Part>  $files
     * @return list<Part>
     *
     * @throws ValidationException keys parts, parts.<i>.<field>
     */
    public static function validate(mixed $parts, array $files, BookletKind $kind): array
    {
        $filled = $kind->filled();
        $known = array_keys($kind->signers());
        $errors = [];
        $out = [];
        $seen = [];
        $parts = is_array($parts) ? array_values($parts) : [];
        if ($parts === []) {
            throw ValidationException::withMessages(['parts' => 'Gardez au moins une partie.']);
        }
        if (count($parts) > self::MAX_PARTS) {
            throw ValidationException::withMessages(['parts' => self::MAX_PARTS.' parties au plus.']);
        }
        foreach ($parts as $i => $row) {
            $row = is_array($row) ? $row : [];
            $text = fn (string $key) => is_string($row[$key] ?? null) ? trim(str_replace("\r\n", "\n", $row[$key])) : '';
            $type = $text('type');
            if (! in_array($type, self::FREE, true) && ! isset($filled[$type])) {
                $errors["parts.$i.type"] = isset($kind->other()->filled()[$type]) ? 'Cette partie n\'existe pas dans ce type de livret.' : 'Type de partie inconnu.';

                continue;
            }
            if (isset($filled[$type]) && isset($seen[$type])) {
                $errors["parts.$i.type"] = 'Cette partie ne figure qu\'une fois.';
            }
            $seen[$type] = true;
            $title = $text('title');
            if ($title === '') {
                $errors["parts.$i.title"] = 'Indiquez le titre.';
            } elseif (mb_strlen($title) > 150) {
                $errors["parts.$i.title"] = '150 caractères au plus.';
            }
            $id = $text('id');
            $part = ['id' => Str::isUuid($id) && ! in_array($id, array_column($out, 'id'), true) ? $id : (string) Str::uuid7(),
                'type' => $type, 'title' => $title, 'enabled' => filter_var($row['enabled'] ?? true, FILTER_VALIDATE_BOOL)];

            if (in_array($type, self::FREE, true)) {
                $signers = is_array($row['signers'] ?? null) ? $row['signers'] : [];
                if (array_diff($signers, $known) !== []) {
                    $errors["parts.$i.signers"] = 'Signataire inconnu.';
                }
                $part['signers'] = array_values(array_intersect($known, $signers));
                if ($type === self::COMMITMENT && $signers === []) {
                    $errors["parts.$i.signers"] = 'Choisissez au moins un signataire.';
                }
            }
            if ($type === self::PDF) {
                $file = $files[$text('file')] ?? null;
                if ($file === null) {
                    $errors["parts.$i.file"] = 'Ajoutez d\'abord le fichier PDF.';
                } else {
                    $part = [...$part, 'file' => $file['file'] ?? '', 'size' => $file['size'] ?? 0, 'sha256' => $file['sha256'] ?? null];
                }
            } elseif (in_array($type, self::FREE, true)) {
                $part['body'] = $text('body');
                if ($part['body'] === '') {
                    $errors["parts.$i.body"] = 'Écrivez le texte.';
                } elseif (mb_strlen($part['body']) > self::MAX_BODY) {
                    $errors["parts.$i.body"] = '60 000 caractères au plus.';
                } elseif (($foreign = BookletText::foreignFields($part['body'], $kind)) !== []) {
                    $errors["parts.$i.body"] = 'Champ sans valeur dans ce type de livret : '.implode(', ', $foreign).'.';
                }
            }
            $out[] = $part;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * The parts of a template for the other kind: what does not exist there
     * is left out, a commitment nobody can sign any more becomes a text.
     *
     * @param  list<Part>  $parts
     * @return array{parts: list<Part>, removed: list<string>} « removed »: what was left out, in words
     */
    public static function convert(array $parts, BookletKind $from, BookletKind $to): array
    {
        [$before, $after, $signers] = [$from->filled(), $to->filled(), $to->signers()];
        $out = [];
        $removed = [];
        foreach ($parts as $part) {
            if (isset($before[$part['type']])) {
                if (! isset($after[$part['type']])) {
                    $removed[] = 'la partie « '.$part['title'].' »';

                    continue;
                }
                $part['title'] = $part['title'] === $before[$part['type']] ? $after[$part['type']] : $part['title'];
            }
            if (isset($part['signers'])) {
                foreach (array_diff($part['signers'], array_keys($signers)) as $gone) {
                    $removed[] = 'le signataire « '.mb_strtolower($from->signers()[$gone] ?? $gone).' » de « '.$part['title'].' »';
                }
                $part['signers'] = array_values(array_intersect(array_keys($signers), $part['signers']));
                if ($part['type'] === self::COMMITMENT && $part['signers'] === []) {
                    $part['type'] = self::TEXT;
                }
            }
            if (isset($part['body'])) {
                foreach ($to->equivalents() as $field => $here) {
                    $part['body'] = str_replace('{'.$field.'}', '{'.$here.'}', $part['body']);
                }
                foreach (BookletText::foreignFields($part['body'], $to) as $field) {
                    $removed[] = 'le champ '.$field.' de « '.$part['title'].' »';
                    $part['body'] = str_replace($field, '…', $part['body']);
                }
            }
            $out[] = $part;
        }

        return ['parts' => $out === [] ? self::defaults($to) : $out, 'removed' => $removed];
    }
}
