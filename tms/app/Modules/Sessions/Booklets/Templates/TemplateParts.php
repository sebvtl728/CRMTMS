<?php

namespace App\Modules\Sessions\Booklets\Templates;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The parts of a booklet template, in the order they are printed (after the
 * cover, always first). Free parts, as many as wanted: « text », « pdf »
 * (an annex inserted as it is) and « commitment » (a text to sign). The
 * others are filled by the application and appear once at most. « signers »:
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

    /** Filled by the application => default title. */
    public const FILLED = [
        'partners' => 'Présentation des partenaires de la formation',
        'team' => 'Équipe pédagogique',
        'pathway' => 'Proposition de parcours individualisé de formation',
        'planning' => 'Planning prévisionnel d\'alternance',
        'months' => 'Suivi de l\'alternance',
        'grid' => 'Grilles d\'évaluation',
        'visits' => 'Suivis en entreprise et accompagnements',
    ];

    /** Who may approve a part at the opening, in the order shown. */
    public const SIGNERS = ['trainee', 'legal', 'tutor', 'employer'];

    public const MAX_PARTS = 60;

    public const MAX_BODY = 60000;

    /** @return list<Part> */
    public static function defaults(): array
    {
        return array_map(fn (string $type, string $title) => ['id' => (string) Str::uuid7(), 'type' => $type, 'title' => $title, 'enabled' => true],
            array_keys(self::FILLED), array_values(self::FILLED));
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
    public static function validate(mixed $parts, array $files): array
    {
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
            if (! in_array($type, self::FREE, true) && ! isset(self::FILLED[$type])) {
                $errors["parts.$i.type"] = 'Type de partie inconnu.';

                continue;
            }
            if (isset(self::FILLED[$type]) && isset($seen[$type])) {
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
                if (array_diff($signers, self::SIGNERS) !== []) {
                    $errors["parts.$i.signers"] = 'Signataire inconnu.';
                }
                $part['signers'] = array_values(array_intersect(self::SIGNERS, $signers));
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
                }
            }
            $out[] = $part;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }
}
