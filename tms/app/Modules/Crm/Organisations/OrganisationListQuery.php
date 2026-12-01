<?php

namespace App\Modules\Crm\Organisations;

use App\Modules\Core\Users\User;
use App\Modules\Crm\Interests\FicheTrainings;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Support\FilterInput;
use App\Modules\Crm\Visibility\CrmVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The « Entreprises » list: filter reading and query building, shared by the
 * page and the Excel export so that both show exactly the same fiches.
 */
final class OrganisationListQuery
{
    public const SORTS = ['name', 'city', 'last_contact_at', 'created_at'];

    /** Filters a saved filter may hold (trashed is a view, never saved). */
    public const SAVABLE = ['q', 'ape', 'status', 'das', 'type', 'sector', 'responsible', 'origin', 'training', 'mine', 'sort', 'dir',
        ...self::TEXT_FILTERS, 'postal_code', 'legal_form', 'establishment_type', 'company_size',
        'last_contact_from', 'last_contact_to', 'created_from', 'created_to'];

    /**
     * Criteria offered once their export column is ticked (« contient »):
     * filter key => columns searched.
     */
    public const TEXT_COLUMNS = [
        'siret' => ['siret'],
        'idcc' => ['idcc'],
        'email' => ['email'],
        'phone' => ['phone'],
        'website' => ['website'],
        'address' => ['address_line1', 'address_line2'],
        'city' => ['city'],
        'country' => ['country'],
    ];

    public const TEXT_FILTERS = ['siret', 'idcc', 'email', 'phone', 'website', 'address', 'city', 'country'];

    /** Referential criteria: filter key => column holding the id of the value. */
    public const REFERENCE_COLUMNS = [
        'legal_form' => 'legal_form_id',
        'establishment_type' => 'establishment_type_id',
        'company_size' => 'company_size_id',
    ];

    /** Date criteria (Paris days, bounds included): prefix => column. */
    public const DATE_COLUMNS = ['last_contact' => 'last_contact_at', 'created' => 'created_at'];

    /**
     * @param  array<array-key, mixed>  $input  query string or saved filter
     * @return array{q: string, ape: ?string, status: ?string, das: ?string, type: ?string, sector: ?string, responsible: ?string, origin: ?string, training: ?string, mine: bool, trashed: bool, sort: string, dir: string, siret: string, idcc: string, email: string, phone: string, website: string, address: string, city: string, country: string, postal_code: string, legal_form: ?string, establishment_type: ?string, company_size: ?string, last_contact_from: ?string, last_contact_to: ?string, created_from: ?string, created_to: ?string}
     */
    public static function filters(array $input, User $user): array
    {
        return [
            'q' => FilterInput::text($input['q'] ?? null),
            'ape' => self::ape($input['ape'] ?? null),
            'status' => FilterInput::oneOf($input['status'] ?? null, array_column(OrganisationStatus::cases(), 'value')),
            'das' => FilterInput::id($input['das'] ?? null),
            'type' => FilterInput::id($input['type'] ?? null),
            'sector' => FilterInput::id($input['sector'] ?? null),
            'responsible' => FilterInput::id($input['responsible'] ?? null),
            'training' => FilterInput::id($input['training'] ?? null),
            'origin' => FilterInput::id($input['origin'] ?? null),
            'mine' => FilterInput::bool($input['mine'] ?? false),
            'trashed' => $user->can(Permissions::FICHES_DELETE) && FilterInput::bool($input['trashed'] ?? false),
            'sort' => FilterInput::oneOf($input['sort'] ?? null, self::SORTS) ?? 'name',
            'dir' => ($input['dir'] ?? null) === 'desc' ? 'desc' : 'asc',
            ...self::columnFilters($input),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array{siret: string, idcc: string, email: string, phone: string, website: string, address: string, city: string, country: string, postal_code: string, legal_form: ?string, establishment_type: ?string, company_size: ?string, last_contact_from: ?string, last_contact_to: ?string, created_from: ?string, created_to: ?string}
     */
    private static function columnFilters(array $input): array
    {
        $text = fn (string $k, int $max = 100): string => FilterInput::text($input[$k] ?? null, $max);
        $id = fn (string $k): ?string => FilterInput::id($input[$k] ?? null);
        $date = fn (string $k): ?string => FilterInput::date($input[$k] ?? null);

        return [
            'siret' => $text('siret'), 'idcc' => $text('idcc'), 'email' => $text('email'), 'phone' => $text('phone'),
            'website' => $text('website'), 'address' => $text('address'), 'city' => $text('city'), 'country' => $text('country'),
            'postal_code' => $text('postal_code', 10),
            'legal_form' => $id('legal_form'), 'establishment_type' => $id('establishment_type'), 'company_size' => $id('company_size'),
            'last_contact_from' => $date('last_contact_from'), 'last_contact_to' => $date('last_contact_to'),
            'created_from' => $date('created_from'), 'created_to' => $date('created_to'),
        ];
    }

    /**
     * Validation rules of the savable filters (saved filter requests).
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'q' => ['string', 'max:100'],
            'ape' => ['string', 'max:10'],
            'status' => [Rule::in(array_column(OrganisationStatus::cases(), 'value'))],
            'das' => ['uuid'],
            'type' => ['uuid'],
            'sector' => ['uuid'],
            'responsible' => ['uuid'],
            'training' => ['uuid'],
            'origin' => ['uuid'],
            'mine' => ['boolean'],
            'sort' => [Rule::in(self::SORTS)],
            'dir' => [Rule::in(['asc', 'desc'])],
            ...array_fill_keys(self::TEXT_FILTERS, ['string', 'max:100']),
            'postal_code' => ['string', 'max:10'],
            ...array_fill_keys(array_keys(self::REFERENCE_COLUMNS), ['uuid']),
            ...array_fill_keys(['last_contact_from', 'last_contact_to', 'created_from', 'created_to'], ['date_format:Y-m-d']),
        ];
    }

    /**
     * @param  array{q: string, ape: ?string, status: ?string, das: ?string, type: ?string, sector: ?string, responsible: ?string, origin: ?string, training: ?string, mine: bool, trashed: bool, sort: string, dir: string, siret: string, idcc: string, email: string, phone: string, website: string, address: string, city: string, country: string, postal_code: string, legal_form: ?string, establishment_type: ?string, company_size: ?string, last_contact_from: ?string, last_contact_to: ?string, created_from: ?string, created_to: ?string}  $filters
     * @return Builder<Organisation>
     */
    public static function build(array $filters, User $user): Builder
    {
        $query = CrmVisibility::organisations(Organisation::query(), $user)
            ->when($filters['trashed'], fn (Builder $q) => $q->onlyTrashed()->whereNull('merged_into_id'))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->search($filters['q']))
            ->when($filters['ape'], fn (Builder $q, string $v) => self::whereApe($q, $v))
            ->when($filters['status'], fn (Builder $q, string $v) => $q->where('status', $v))
            ->when($filters['sector'], fn (Builder $q, string $v) => $q->where('sector_id', $v))
            ->when($filters['origin'], fn (Builder $q, string $v) => $q->where('origin_id', $v))
            ->when($filters['responsible'], fn (Builder $q, string $v) => $q->where('responsible_user_id', $v))
            ->when($filters['training'], fn (Builder $q, string $v) => FicheTrainings::filter($q, $v, 'organisations'))
            ->when($filters['mine'], fn (Builder $q) => $q->where('responsible_user_id', $user->getKey()))
            ->when($filters['das'], fn (Builder $q, string $v) => $q->whereIn('id', DB::table('organisation_das')->select('organisation_id')->where('das_id', $v)))
            ->when($filters['type'], fn (Builder $q, string $v) => $q->whereIn('id', DB::table('organisation_types')->select('organisation_id')->where('type_id', $v)));

        self::whereColumns($query, $filters);

        if ($filters['sort'] === 'last_contact_at') {
            $query->orderByRaw('organisations.last_contact_at '.$filters['dir'].' nulls last');
        } else {
            $query->orderBy($filters['sort'], $filters['dir']);
        }

        return $query->orderBy('name')->orderBy('id');
    }

    /**
     * Criteria of the ticked export columns. « Contient » is an ILIKE with the
     * wildcards of the user escaped; the postal code matches by prefix
     * (« 69 » = the department). Dates are Paris days: the session time zone
     * is Europe/Paris, so « < next day » covers the whole last day.
     *
     * @param  Builder<Organisation>  $query
     * @param  array<string, mixed>  $filters
     */
    private static function whereColumns(Builder $query, array $filters): void
    {
        foreach (self::TEXT_COLUMNS as $key => $columns) {
            $value = $filters[$key] ?? '';
            if (is_string($value) && $value !== '') {
                $pattern = '%'.self::escapeLike($value).'%';
                $query->where(function (Builder $q) use ($columns, $pattern) {
                    foreach ($columns as $column) {
                        $q->orWhere('organisations.'.$column, 'ilike', $pattern);
                    }
                });
            }
        }
        $postal = $filters['postal_code'] ?? '';
        if (is_string($postal) && $postal !== '') {
            $query->where('organisations.postal_code', 'like', self::escapeLike($postal).'%');
        }
        foreach (self::REFERENCE_COLUMNS as $key => $column) {
            $id = $filters[$key] ?? null;
            if (is_string($id)) {
                $query->where('organisations.'.$column, $id);
            }
        }
        foreach (self::DATE_COLUMNS as $prefix => $column) {
            $from = $filters[$prefix.'_from'] ?? null;
            $to = $filters[$prefix.'_to'] ?? null;
            if (is_string($from)) {
                $query->where('organisations.'.$column, '>=', $from);
            }
            if (is_string($to)) {
                $query->where('organisations.'.$column, '<', CarbonImmutable::parse($to)->addDay()->toDateString());
            }
        }
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * APE (NAF) code or family typed by the user, normalised like the stored
     * key: « 56.10a » → « 5610A », « 56 » → « 56 ». Anything that cannot be the
     * start of a code (« restaurant », « 5610AB ») is « no filter ».
     */
    public static function ape(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $code = mb_strtoupper(str_replace(['.', ' '], '', $value));

        return preg_match('/^(\d{1,4}|\d{4}[A-Z])$/', $code) === 1 ? $code : null;
    }

    /**
     * Prefix match on the generated `naf_key` (collation C) written as a range
     * (key ≥ « 56 » and key < « 57 »): LIKE and upper() are not leakproof and
     * would keep the index out of reach under row-level security.
     *
     * @param  Builder<Organisation>  $query
     * @return Builder<Organisation>
     */
    private static function whereApe(Builder $query, string $code): Builder
    {
        $next = substr($code, 0, -1).chr(ord($code[strlen($code) - 1]) + 1);

        return $query->where('organisations.naf_key', '>=', $code)->where('organisations.naf_key', '<', $next);
    }
}
