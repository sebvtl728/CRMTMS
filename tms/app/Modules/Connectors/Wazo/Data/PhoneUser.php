<?php

namespace App\Modules\Connectors\Wazo\Data;

/** A user of the phone system, free of any Wazo field name. */
final readonly class PhoneUser
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $email = null,
        public ?string $extension = null,
    ) {}

    /**
     * A user of wazo-confd; null without an identifier.
     *
     * @param  array<array-key, mixed>  $row
     */
    public static function fromApi(array $row): ?self
    {
        $id = self::text($row['uuid'] ?? null);
        if ($id === null) {
            return null;
        }
        $name = trim(self::text($row['firstname'] ?? null).' '.self::text($row['lastname'] ?? null));
        $extension = data_get($row, 'lines.0.extensions.0.exten');

        return new self($id, $name === '' ? 'Sans nom' : $name, self::text($row['email'] ?? null), self::text($extension));
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 255) : null;
    }
}
