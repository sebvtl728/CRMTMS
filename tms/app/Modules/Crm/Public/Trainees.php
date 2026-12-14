<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\Geo\Countries;
use App\Modules\Core\Identity\Nir;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Duplicates\DuplicateFinder;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Organisations\OrganisationStatus;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\People\PersonRequest;
use App\Modules\Crm\Permissions as CrmPermissions;
use App\Modules\Crm\Support\DasLinks;
use App\Modules\Crm\Support\ReferenceRules;
use App\Modules\Crm\Visibility\CrmVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Public façade of the people as trainees (lot 2a, enrolments).
 *
 * The search covers every person of the organisme (out of the trash, not
 * anonymised), whatever the CRM visibility of the user, so that a user
 * limited to his DAS finds the existing person instead of creating a
 * duplicate (spec § 9). It returns the minimal identity only: name, first
 * name, birth date, current entreprise. The endpoint exposing it is
 * restricted to sessions.sessions.update by the caller.
 */
final class Trainees
{
    private const MAX_LIMIT = 50;

    /** Fields a trainee is created with. */
    /** Fields of the training profile updateProfile() accepts. */
    private const PROFILE_FIELDS = [
        'education_level_id', 'professional_situation_id', 'birth_date',
        // Administrative identity (Marchés M6b, Région trainee import).
        'birth_name', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'nir',
    ];

    /** Columns read by identities(), the only way out of the NIR in clear. */
    private const IDENTITY = [
        'civility', 'last_name', 'first_name', 'birth_name', 'birth_date', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'nir',
        'email', 'phone', 'mobile', 'address_line1', 'address_line2', 'postal_code', 'city', 'professional_situation_id', 'education_level_id',
    ];

    /** Keys of the administrative identity (Région trainee import) updateProfile() accepts. */
    public const ADMINISTRATIVE = ['birth_name', 'nationality', 'birth_country', 'birth_place', 'birth_insee_code', 'nir'];

    public const IDENTITY_MESSAGES = [
        'nationality.in' => 'Pays inconnu.',
        'birth_country.in' => 'Pays inconnu.',
        'birth_insee_code.regex' => 'Code INSEE invalide.',
        'birth_name.regex' => 'Le nom de naissance ne doit pas contenir de chiffres.',
    ];

    private const FIELDS = ['civility', 'first_name', 'last_name', 'email', 'phone', 'mobile', 'address_line1', 'address_line2', 'postal_code', 'city', 'birth_date', 'is_individual'];

    /** Fields of a person compared and completed by complete() (information meetings). */
    public const COMPARABLE = [
        'civility', 'first_name', 'last_name', 'birth_date', 'email', 'mobile', 'phone',
        'address_line1', 'address_line2', 'postal_code', 'city', 'education_level_id', 'professional_situation_id',
    ];

    public function __construct(private readonly DuplicateFinder $duplicates) {}

    /**
     * Identity values cleaned as the person form does (trimmed, names and
     * e-mail normalised), for a module that checks them before create().
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalise(array $data): array
    {
        return PersonRequest::normalise($data);
    }

    /**
     * People whose name or e-mail contains every word of $q (accent- and
     * case-insensitive); the active employees of $organisationId first, then
     * by name.
     *
     * @return list<array{id: string, last_name: string, first_name: ?string, birth_date: ?string, organisation_label: ?string}>
     */
    public function search(string $q, ?string $organisationId = null, int $limit = 15): array
    {
        $words = preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return [];
        }

        $query = Person::query()->whereNull('people.anonymised_at');
        foreach ($words as $word) {
            $query->whereRaw('people.search_vector like public.immutable_unaccent(lower(?))', ['%'.addcslashes($word, '\\%_').'%']);
        }
        if ($organisationId !== null && Str::isUuid($organisationId)) {
            $query->orderByRaw('case when exists (select 1 from affiliations a where a.person_id = people.id and a.organisation_id = ? and a.ended_on is null and a.deleted_at is null) then 0 else 1 end', [$organisationId]);
        }

        return self::rows($query->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id')->limit(max(1, min($limit, self::MAX_LIMIT))));
    }

    /**
     * Ids of the people (trash included, anonymised ones excluded) whose name
     * or e-mail contains every word of $q, as a subquery without limit: for a
     * module filtering its own records by person (whereIn).
     */
    public function matchingIds(string $q): \Illuminate\Database\Query\Builder
    {
        $query = Person::withTrashed()->whereNull('people.anonymised_at')->select('people.id');
        $words = preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            $query->whereRaw('false');
        }
        foreach ($words as $word) {
            $query->whereRaw('people.search_vector like public.immutable_unaccent(lower(?))', ['%'.addcslashes($word, '\\%_').'%']);
        }

        return $query->toBase();
    }

    /**
     * Creates an ordinary person of the CRM (journaled), optionally employed
     * by $data['organisation_id'] and given the DAS $data['das_ids'] (active
     * DAS of the organisme: those of the training the trainee is enrolled
     * on, so that a user limited to his DAS keeps seeing her). Throws DuplicateTrainee when similar
     * people exist (same rules as the person form), unless
     * $data['confirm_duplicate'] is true; ValidationException (French
     * messages) on invalid data.
     *
     * @param  array<string, mixed>  $data
     * @return string the new person's id
     */
    public function create(array $data): string
    {
        $input = [
            ...PersonRequest::normalise(array_intersect_key($data, array_flip(self::FIELDS))),
            ...array_intersect_key($data, array_flip(['is_individual', 'organisation_id', 'das_ids'])),
        ];
        $rules = array_intersect_key(PersonRequest::fieldRules(), array_flip(self::FIELDS));
        $rules['organisation_id'] = ['nullable', 'uuid', Rule::exists(Organisation::class, 'id')->whereNull('deleted_at')];
        $rules['das_ids'] = ['nullable', 'array', 'max:20'];
        $rules['das_ids.*'] = ['distinct', ...ReferenceRules::item(ReferenceList::Das)];
        foreach (self::profileRules(null) as $key => $rule) {
            if (array_key_exists($key, $data)) {
                $input[$key] = $data[$key];
                $rules[$key] = $rule;
            }
        }

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($input, $rules, PersonRequest::validationMessages())->validate();
        $organisationId = $validated['organisation_id'] ?? null;
        /** @var list<string> $dasIds */
        $dasIds = array_values($validated['das_ids'] ?? []);
        unset($validated['organisation_id'], $validated['das_ids']);

        if (($data['confirm_duplicate'] ?? false) !== true) {
            $found = $this->duplicates->forPerson($validated);
            if ($found->isNotEmpty()) {
                throw new DuplicateTrainee(self::rows(Person::query()->whereNull('people.anonymised_at')->whereKey($found->pluck('id')->all())->orderBy('people.last_name')->orderBy('people.id')));
            }
        }

        return DB::transaction(function () use ($validated, $organisationId, $dasIds): string {
            $person = Person::query()->create([...$validated, 'country' => 'FR', 'status' => OrganisationStatus::Prospect->value]);
            if (is_string($organisationId)) {
                Affiliation::query()->create(['person_id' => $person->id, 'organisation_id' => $organisationId]);
            }
            app(DasLinks::class)->add($person, $dasIds);

            return $person->id;
        });
    }

    /**
     * Contact details and training profile of a person out of anonymisation
     * (trashed included: a record that points to her keeps showing her);
     * null when unknown or anonymised.
     *
     * @return array{id: string, label: string, email: ?string, phone: ?string, mobile: ?string, birth_date: ?string, education_level_id: ?string, professional_situation_id: ?string, trashed: bool}|null
     */
    public function profile(string $personId): ?array
    {
        $person = Str::isUuid($personId) ? Person::withTrashed()->whereNull('people.anonymised_at')->find($personId) : null;
        if ($person === null) {
            return null;
        }

        return [
            'id' => $person->id,
            'label' => $person->fullName(),
            'email' => $person->email,
            'phone' => $person->phone,
            'mobile' => $person->mobile,
            'birth_date' => $person->birth_date?->toDateString(),
            'education_level_id' => $person->education_level_id,
            'professional_situation_id' => $person->professional_situation_id,
            'trashed' => $person->trashed(),
        ];
    }

    /**
     * Updates the training profile of a person: only the keys present in
     * $changes (education_level_id, professional_situation_id, birth_date as
     * Y-m-d) are changed, a present null clears the value, an absent key is
     * kept. Reference values must be active ones of their list, or the one
     * already stored. Journaled like any change of the fiche (the birth date
     * as a personal value). InvalidArgumentException on an unknown key;
     * ValidationException (French messages) on invalid data; a missing or
     * anonymised person is a ModelNotFoundException.
     *
     * @param  array<string, string|null>  $changes
     */
    public function updateProfile(string $personId, array $changes): void
    {
        $unknown = array_diff(array_keys($changes), self::PROFILE_FIELDS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Champ de profil inconnu : '.implode(', ', $unknown));
        }

        $person = Str::isUuid($personId) ? Person::query()->whereNull('people.anonymised_at')->find($personId) : null;
        if ($person === null) {
            throw (new ModelNotFoundException)->setModel(Person::class, [$personId]);
        }

        $rules = array_intersect_key([
            'education_level_id' => ['nullable', ...ReferenceRules::item(ReferenceList::EducationLevel, $person->education_level_id)],
            'professional_situation_id' => ['nullable', ...ReferenceRules::item(ReferenceList::ProfessionalSituation, $person->professional_situation_id)],
            'birth_date' => PersonRequest::fieldRules()['birth_date'],
            ...self::identityRules(),
        ], $changes);

        /** @var array<string, string|null> $validated */
        $validated = Validator::make(
            $changes,
            $rules,
            [...PersonRequest::validationMessages(), ...self::IDENTITY_MESSAGES],
            ['education_level_id' => 'niveau de diplôme', 'professional_situation_id' => 'situation professionnelle'],
        )->validate();
        if (array_key_exists('nir', $validated)) {
            $validated['nir'] = Nir::parse($validated['nir']); // 13 characters, without the key
        }
        foreach (['birth_name', 'birth_place'] as $key) {
            if (array_key_exists($key, $validated)) {
                $validated[$key] = trim((string) $validated[$key]) === '' ? null : trim((string) $validated[$key]);
            }
        }
        if (isset($validated['birth_insee_code'])) {
            $validated['birth_insee_code'] = strtoupper($validated['birth_insee_code']);
        }

        DB::transaction(fn () => $person->update($validated));
    }

    /**
     * The people similar to $data (same rules as the person form: name,
     * e-mail, phone, town), whatever the CRM visibility of the user, as the
     * minimal identity of rows(); nothing is created.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{id: string, last_name: string, first_name: ?string, birth_date: ?string, organisation_label: ?string}>
     */
    public function similar(array $data): array
    {
        $found = $this->duplicates->forPerson(PersonRequest::normalise(array_intersect_key($data, array_flip(self::FIELDS))));
        if ($found->isEmpty()) {
            return [];
        }

        return self::rows(Person::query()->whereNull('people.anonymised_at')->whereKey($found->pluck('id')->all())->orderBy('people.last_name')->orderBy('people.id'));
    }

    /**
     * The COMPARABLE values of a person (birth date Y-m-d), null when missing
     * or anonymised.
     *
     * @return array<string, string|null>|null
     */
    public function comparable(string $personId): ?array
    {
        $person = Str::isUuid($personId) ? Person::query()->whereNull('people.anonymised_at')->find($personId) : null;
        if ($person === null) {
            return null;
        }
        $values = [];
        foreach (self::COMPARABLE as $key) {
            $value = $key === 'birth_date' ? $person->birth_date?->toDateString() : $person->getAttribute($key);
            $values[$key] = $value === null || $value === '' ? null : (string) $value;
        }

        return $values;
    }

    /** Whether $user may see that person's record (crm.fiches.view within its scope). */
    public function mayView(string $personId, User $user): bool
    {
        $person = Str::isUuid($personId) ? Person::query()->whereNull('people.anonymised_at')->find($personId) : null;

        return $person !== null && CrmVisibility::allows($user, CrmPermissions::FICHES_VIEW, $person);
    }

    /** Whether $user may change that person (crm.fiches.update within its scope). */
    public function mayUpdate(string $personId, User $user): bool
    {
        $person = Str::isUuid($personId) ? Person::query()->whereNull('people.anonymised_at')->find($personId) : null;

        return $person !== null && CrmVisibility::allows($user, CrmPermissions::FICHES_UPDATE, $person);
    }

    /**
     * Completes a person from $data (COMPARABLE keys): an empty field takes
     * the given value, a filled one is replaced only when its key is in
     * $replace. Nothing is written (false) unless $by may update the person.
     * Journaled like any change of the fiche (personal values masked).
     * ValidationException (French messages) on invalid data.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $replace
     */
    public function complete(string $personId, array $data, array $replace, User $by): bool
    {
        $person = Str::isUuid($personId) ? Person::query()->whereNull('people.anonymised_at')->find($personId) : null;
        if ($person === null || ! CrmVisibility::allows($by, CrmPermissions::FICHES_UPDATE, $person)) {
            return false;
        }
        $current = $this->comparable($personId) ?? [];
        $given = PersonRequest::normalise(array_intersect_key($data, array_flip(self::COMPARABLE)));
        foreach (['education_level_id', 'professional_situation_id'] as $key) {
            if (array_key_exists($key, $data)) {
                $given[$key] = $data[$key];
            }
        }
        $changes = [];
        foreach ($given as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (($current[$key] ?? null) === null || in_array($key, $replace, true)) {
                $changes[$key] = $value;
            }
        }
        if ($changes === []) {
            return true;
        }
        $rules = [...array_intersect_key(PersonRequest::fieldRules(), $changes), ...array_intersect_key(self::profileRules($person), $changes)];
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($changes, $rules, PersonRequest::validationMessages())->validate();

        DB::transaction(fn () => $person->update($validated));

        return true;
    }

    /**
     * Flags a person « Particulier » (the contractant of her own dossier),
     * journaled like any change of the fiche; already flagged: unchanged.
     * False when unknown, in the trash or anonymised.
     */
    public function markIndividual(string $personId): bool
    {
        $person = Str::isUuid($personId) ? Person::query()->whereNull('people.anonymised_at')->find($personId) : null;
        if ($person === null) {
            return false;
        }
        if (! $person->is_individual) {
            $person->update(['is_individual' => true]);
        }

        return true;
    }

    /** Adds the DAS $dasId to a person (kept if already there). */
    public function addDas(string $personId, string $dasId): void
    {
        $person = Person::query()->whereNull('people.anonymised_at')->findOrFail($personId);
        app(DasLinks::class)->add($person, [$dasId]);
    }

    /**
     * The administrative identity of people (Région trainee import), NIR in
     * clear: the only way out of it. One query; anonymised people left out,
     * the trash included.
     *
     * @param  list<string>  $personIds
     * @return array<string, array{civility: ?string, last_name: string, first_name: ?string, birth_name: ?string, birth_date: ?string, nationality: ?string, birth_country: ?string, birth_place: ?string, birth_insee_code: ?string, nir: ?string, email: ?string, phone: ?string, mobile: ?string, address_line1: ?string, address_line2: ?string, postal_code: ?string, city: ?string, professional_situation_id: ?string, education_level_id: ?string}>
     */
    public function identities(array $personIds): array
    {
        $ids = array_values(array_filter($personIds, fn ($id) => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }
        $rows = [];
        foreach (Person::withTrashed()->whereIn('people.id', $ids)->whereNull('people.anonymised_at')->get(['id', ...self::IDENTITY]) as $person) {
            $row = [];
            foreach (self::IDENTITY as $column) {
                $value = $person->getAttribute($column);
                $row[$column] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value === null ? null : (string) $value);
            }
            $row['last_name'] = (string) $row['last_name'];
            /** @var array{civility: ?string, last_name: string, first_name: ?string, birth_name: ?string, birth_date: ?string, nationality: ?string, birth_country: ?string, birth_place: ?string, birth_insee_code: ?string, nir: ?string, email: ?string, phone: ?string, mobile: ?string, address_line1: ?string, address_line2: ?string, postal_code: ?string, city: ?string, professional_situation_id: ?string, education_level_id: ?string} $row */
            $rows[(string) $person->id] = $row;
        }

        return $rows;
    }

    /**
     * Rules of the administrative identity (ADMINISTRATIVE keys), for a form
     * of another module checking it before updateProfile() (French messages
     * in IDENTITY_MESSAGES).
     *
     * @return array<string, list<mixed>>
     */
    public static function identityRules(): array
    {
        $country = fn (string $attribute, mixed $value, \Closure $fail) => Countries::exists((string) $value) ? null : $fail('Pays inconnu.');

        return [
            'birth_name' => ['nullable', 'string', 'max:255', 'regex:/^[^0-9]*$/u'],
            'nationality' => ['nullable', 'string', $country],
            'birth_country' => ['nullable', 'string', $country],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'birth_insee_code' => ['nullable', 'string', 'regex:/^(\d{5}|2[ABab]\d{3})$/'],
            'nir' => ['nullable', 'string', fn (string $attribute, mixed $value, \Closure $fail) => Nir::parse((string) $value) === null
                ? $fail('N° de sécurité sociale invalide (13 caractères, ou 15 avec la clé).') : null],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function profileRules(?Person $person): array
    {
        return [
            'education_level_id' => ['nullable', ...ReferenceRules::item(ReferenceList::EducationLevel, $person?->education_level_id)],
            'professional_situation_id' => ['nullable', ...ReferenceRules::item(ReferenceList::ProfessionalSituation, $person?->professional_situation_id)],
        ];
    }

    /**
     * Minimal identity of the people of $query; the current entreprise is
     * that of the latest active affiliation.
     *
     * @param  Builder<Person>  $query
     * @return list<array{id: string, last_name: string, first_name: ?string, birth_date: ?string, organisation_label: ?string}>
     */
    private static function rows(Builder $query): array
    {
        $current = Organisation::query()->select('organisations.name')
            ->join('affiliations', 'affiliations.organisation_id', '=', 'organisations.id')
            ->whereColumn('affiliations.person_id', 'people.id')
            ->whereNull('affiliations.ended_on')->whereNull('affiliations.deleted_at')
            ->orderByRaw('affiliations.started_on desc nulls last')->orderByDesc('affiliations.created_at')
            ->limit(1);

        return $query->select(['people.id', 'people.last_name', 'people.first_name', 'people.birth_date'])
            ->addSelect(['organisation_label' => $current])
            ->get()
            ->map(fn (Person $p): array => [
                'id' => $p->id,
                'last_name' => $p->last_name,
                'first_name' => $p->first_name,
                'birth_date' => $p->birth_date?->toDateString(),
                'organisation_label' => $p->getAttribute('organisation_label'),
            ])->values()->all();
    }
}
