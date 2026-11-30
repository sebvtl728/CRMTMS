<?php

namespace App\Modules\Crm\Public;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\OfficialOpcos;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Organisations\OrganisationStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Public façade of the funders for the invoicing (Finance › Financeurs,
 * spec 2026-11-30 § 5.1). A funder is an entreprise fiche carrying an
 * organisation type flagged meta.funder; meta.funder_kind tells an OPCO
 * (« opco ») from a public funder (« public », also without kind). Reads
 * ignore the CRM visibility: the caller holds finance.funders.*.
 *
 * @phpstan-type FunderType array{id: string, label: string, kind: string}
 * @phpstan-type Funder array{id: string, name: string, siret: ?string, types: list<FunderType>}
 */
final class Funders
{
    public const OPCO = 'opco';

    public const PUBLIC = 'public';

    public const NO_TYPE = 'Aucun type d\'organisation « financeur » n\'est actif : ajoutez-en un dans Administration › Listes (Types d\'organisation).';

    /**
     * The active funder types, in the order of the list.
     *
     * @return list<FunderType>
     */
    public function types(): array
    {
        return ReferenceItem::query()->where('list', ReferenceList::OrganisationType)->where('is_active', true)
            ->orderBy('position')->get(['id', 'label', 'meta'])
            ->filter(fn (ReferenceItem $i) => ($i->meta['funder'] ?? false) === true)
            ->map(fn (ReferenceItem $i) => self::type($i))->values()->all();
    }

    /**
     * The funders of the organisme (fiches out of the trash with a funder
     * type), by name, in two queries.
     *
     * @return list<Funder>
     */
    public function all(): array
    {
        return $this->fetch(null);
    }

    /**
     * One funder; null when unknown, trashed or without a funder type.
     *
     * @return Funder|null
     */
    public function find(string $organisationId): ?array
    {
        return Str::isUuid($organisationId) ? ($this->fetch($organisationId)[0] ?? null) : null;
    }

    /**
     * The fiche of a funder of the catalogue: the existing one (same SIRET,
     * else the same name — accents, case and punctuation aside — or, for an
     * OPCO of the official list, one of its names), given the funder type of
     * $kind when it lacks one; otherwise a new fiche (« Client », FR). Never
     * a duplicate.
     *
     * @param  'opco'|'public'  $kind
     * @param  string|null  $opcoKey  the key of an official OPCO (officialOpcos())
     * @return array{id: string, created: bool}
     *
     * @throws \InvalidArgumentException no active funder type
     */
    public function ensure(string $name, string $kind, ?string $opcoKey = null, ?string $siret = null): array
    {
        $typeId = $this->typeFor($kind) ?? throw new \InvalidArgumentException(self::NO_TYPE);

        return DB::transaction(function () use ($name, $opcoKey, $siret, $typeId): array {
            $existing = $this->existing($name, $opcoKey, $siret);
            if ($existing !== null) {
                $this->attachType($existing, $typeId);

                return ['id' => $existing, 'created' => false];
            }
            $organisation = Organisation::query()->create([
                'name' => $name, 'siret' => $siret, 'country' => 'FR', 'status' => OrganisationStatus::Client->value,
            ]);
            $this->attachType($organisation->id, $typeId);

            return ['id' => $organisation->id, 'created' => true];
        });
    }

    /**
     * The existing live fiche of a funder of the catalogue, null without one.
     */
    public function existing(string $name, ?string $opcoKey = null, ?string $siret = null): ?string
    {
        if ($siret !== null && $siret !== '') {
            $id = Organisation::query()->where('siret', $siret)->value('id');
            if (is_string($id)) {
                return $id;
            }
        }
        $terms = $opcoKey !== null ? OfficialOpcos::searchTerms($opcoKey) : [$name];
        $candidates = Organisation::query()
            ->where(function ($query) use ($terms): void {
                foreach ($terms as $term) {
                    $query->orWhere(fn ($q) => $q->search($term));
                }
            })
            ->orderByRaw('length(name)')->orderBy('name')->limit(50)->get(['id', 'name']);
        $match = $candidates->first(fn (Organisation $o) => $opcoKey !== null
            ? OfficialOpcos::names($opcoKey, $o->name)
            : self::comparable($o->name) === self::comparable($name));

        return $match?->id;
    }

    /**
     * Makes a live entreprise a funder: adds the funder type $typeId.
     *
     * @return bool false when the fiche or the type is unknown
     */
    public function markAsFunder(string $organisationId, string $typeId): bool
    {
        if (! Str::isUuid($organisationId) || ! in_array($typeId, array_column($this->types(), 'id'), true)
            || ! Organisation::query()->whereKey($organisationId)->exists()) {
            return false;
        }
        $this->attachType($organisationId, $typeId);

        return true;
    }

    /**
     * The eleven official OPCO (key, label).
     *
     * @return list<array{key: string, label: string}>
     */
    public function officialOpcos(): array
    {
        return array_map(fn (array $o) => ['key' => $o['key'], 'label' => $o['label']], OfficialOpcos::options());
    }

    /** Whether the name of a fiche is the name of this official OPCO. */
    public function namesOpco(string $opcoKey, string $name): bool
    {
        return OfficialOpcos::names($opcoKey, $name);
    }

    /** A name compared accents, case and punctuation aside. */
    public static function comparable(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name))));
    }

    /**
     * @return list<Funder>
     */
    private function fetch(?string $organisationId): array
    {
        $types = array_column($this->types(), null, 'id');
        if ($types === []) {
            return [];
        }
        $links = DB::table('organisation_types')->whereIn('type_id', array_keys($types))
            ->when($organisationId !== null, fn ($q) => $q->where('organisation_id', $organisationId))
            ->get(['organisation_id', 'type_id'])
            ->groupBy('organisation_id');
        if ($links->isEmpty()) {
            return [];
        }

        return Organisation::query()->whereKey($links->keys()->all())->orderBy('name')->get(['id', 'name', 'siret'])
            ->map(fn (Organisation $o) => [
                'id' => $o->id,
                'name' => $o->name,
                'siret' => $o->siret,
                'types' => array_values(array_map(fn ($l) => $types[$l->type_id], $links[$o->id]->all())),
            ])->values()->all();
    }

    private function typeFor(string $kind): ?string
    {
        $types = $this->types();
        foreach ($types as $type) {
            if ($type['kind'] === $kind) {
                return $type['id'];
            }
        }

        return $types[0]['id'] ?? null;
    }

    private function attachType(string $organisationId, string $typeId): void
    {
        $organisation = Organisation::query()->findOrFail($organisationId);
        $organisation->types()->syncWithoutDetaching([$typeId => ['tenant_id' => $organisation->tenant_id]]);
    }

    /**
     * @return FunderType
     */
    private static function type(ReferenceItem $item): array
    {
        return ['id' => $item->id, 'label' => $item->label, 'kind' => ($item->meta['funder_kind'] ?? null) === self::OPCO ? self::OPCO : self::PUBLIC];
    }
}
