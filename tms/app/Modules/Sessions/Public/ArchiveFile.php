<?php

namespace App\Modules\Sessions\Public;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Tenancy\TenantStorage;
use Closure;
use Illuminate\Support\Facades\Storage;

/**
 * A file a family of pieces puts in the archive of a session. Its bytes are
 * read (or rendered) only while the ZIP is built; read() throws when the
 * file is lost or no longer matches its sha256.
 */
final readonly class ArchiveFile
{
    /** Copied from its archive, its sha256 checked. */
    public const ARCHIVED = 'archived';

    /** Deposited by someone (a scan, a paper test), without sha256. */
    public const DEPOSITED = 'deposited';

    /** Rendered when the archive is built: it shows the current data. */
    public const GENERATED = 'generated';

    /** @var array<string, string> */
    public const ORIGINS = [
        self::ARCHIVED => 'copie vérifiée de l\'archive',
        self::DEPOSITED => 'fichier déposé',
        self::GENERATED => 'édité le jour de l\'export',
    ];

    /**
     * @param  string  $name  file name with its extension
     * @param  Closure(): string  $read
     */
    private function __construct(public string $name, public string $origin, private Closure $read) {}

    /** @param  Closure(): string  $read  checks the sha256 itself */
    public static function archived(string $name, Closure $read): self
    {
        return new self($name, self::ARCHIVED, $read);
    }

    /** @param  Closure(): string  $read */
    public static function generated(string $name, Closure $read): self
    {
        return new self($name, self::GENERATED, $read);
    }

    /** A stored file of the tenant; checked against $sha256 when it has one. */
    public static function stored(string $name, string $path, ?string $sha256 = null): self
    {
        return new self($name, $sha256 === null ? self::DEPOSITED : self::ARCHIVED, function () use ($path, $sha256): string {
            // The area is only there to build the root of the tenant's files.
            $root = dirname(TenantStorage::path('exports')).'/';
            $disk = Storage::disk(TenantStorage::DISK);
            $bytes = str_starts_with($path, $root) && ! str_contains($path, '..') && $disk->exists($path) ? $disk->get($path) : null;
            if ($bytes === null || ($sha256 !== null && ! hash_equals($sha256, hash('sha256', $bytes)))) {
                throw new UserFacingHttpException(410, 'Le fichier est introuvable ou a été modifié.');
            }

            return $bytes;
        });
    }

    public function read(): string
    {
        return ($this->read)();
    }
}
