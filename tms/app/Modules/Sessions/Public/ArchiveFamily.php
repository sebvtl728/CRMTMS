<?php

namespace App\Modules\Sessions\Public;

use Closure;

/**
 * A family of pieces of the archive of a session (« Convocations »…): where
 * it stands, in one short sentence, and its files. The folder (« 03-… »)
 * also gives its place in the list. The indicators are those of the Qualiopi
 * referential the pieces help to document: never a promise of conformity.
 */
final readonly class ArchiveFamily
{
    public const PRESENT = 'present';

    public const PARTIAL = 'partial';

    public const MISSING = 'missing';

    /** Nothing to expect for this session. */
    public const NA = 'na';

    /** The viewer's rights do not reach these pieces: never « missing ». */
    public const HIDDEN = 'hidden';

    /** Octopus-ERP does not hold these pieces. */
    public const OUTSIDE = 'outside';

    public const STATES = [
        self::PRESENT => 'Présent',
        self::PARTIAL => 'Incomplet',
        self::MISSING => 'Manquant',
        self::NA => 'Sans objet',
        self::HIDDEN => 'Non visible',
        self::OUTSIDE => 'Hors Octopus',
    ];

    public const HIDDEN_TEXT = 'Non visible avec vos droits.';

    /**
     * @param  list<int>  $indicators
     * @param  string|null  $href  where to complete it: « ?etape=<step>#<anchor> » on the session page, or a path
     * @param  (Closure(): list<ArchiveFile>)|null  $files  called only while the ZIP is built
     * @param  bool  $sensitive  health data: joined only when the user asks for it
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $folder,
        public array $indicators,
        public string $state,
        public string $text,
        public ?string $href = null,
        public ?Closure $files = null,
        public bool $sensitive = false,
    ) {}

    /** @param  list<int>  $indicators */
    public static function hidden(string $key, string $title, string $folder, array $indicators): self
    {
        return new self($key, $title, $folder, $indicators, self::HIDDEN, self::HIDDEN_TEXT);
    }

    /** The state of « $done sur $total ». */
    public static function progress(int $done, int $total): string
    {
        return match (true) {
            $total === 0 => self::NA,
            $done >= $total => self::PRESENT,
            $done === 0 => self::MISSING,
            default => self::PARTIAL,
        };
    }
}
