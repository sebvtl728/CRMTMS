<?php

namespace App\Modules\Finance\Funders;

use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;

/**
 * The catalogue of the usual funders (spec 2026-11-30 § 5.2), kept in the
 * code: national public funders, the regions (each organisme ticks its
 * own) and the eleven OPCO of Crm\Public\Funders::officialOpcos(). Only
 * names and two safe rules: every one pays the organisme directly; the
 * State and the regions, public bodies, take their invoices on Chorus Pro.
 * SIRET, service codes, delays and documents are the organisme's to fill.
 */
final class FunderCatalogue
{
    public const GROUPS = ['national' => 'Financeurs publics nationaux', 'region' => 'Régions', 'opco' => 'OPCO'];

    /** @var array<string, string> key => name */
    private const NATIONAL = [
        'france_travail' => 'France Travail',
        'caisse_des_depots' => 'Caisse des dépôts (Mon Compte Formation)',
        'agefiph' => 'Agefiph',
        'fiphfp' => 'FIPHFP',
        'transitions_pro' => 'Transitions Pro',
        'etat_dreets' => 'État (DREETS)',
    ];

    /** @var array<string, string> key => name */
    private const REGIONS = [
        'region_ara' => 'Région Auvergne-Rhône-Alpes',
        'region_bfc' => 'Région Bourgogne-Franche-Comté',
        'region_bretagne' => 'Région Bretagne',
        'region_cvl' => 'Région Centre-Val de Loire',
        'region_corse' => 'Collectivité de Corse',
        'region_grand_est' => 'Région Grand Est',
        'region_hdf' => 'Région Hauts-de-France',
        'region_idf' => 'Région Île-de-France',
        'region_normandie' => 'Région Normandie',
        'region_na' => 'Région Nouvelle-Aquitaine',
        'region_occitanie' => 'Région Occitanie',
        'region_pdl' => 'Région Pays de la Loire',
        'region_paca' => 'Région Provence-Alpes-Côte d\'Azur',
        'region_guadeloupe' => 'Région Guadeloupe',
        'region_martinique' => 'Collectivité territoriale de Martinique',
        'region_guyane' => 'Collectivité territoriale de Guyane',
        'region_reunion' => 'Région Réunion',
        'region_mayotte' => 'Département de Mayotte',
    ];

    /** Public bodies invoiced through Chorus Pro. */
    private const CHORUS = ['etat_dreets'];

    public const NOTHING = 'Cochez au moins un financeur.';

    public function __construct(private readonly Funders $funders, private readonly FunderProfiles $profiles, private readonly AuditRecorder $audit) {}

    /**
     * Every entry: key, name, group, kind (opco | public) and, for an OPCO,
     * its official key.
     *
     * @return list<array{key: string, name: string, group: string, kind: string, opco: ?string}>
     */
    public function entries(): array
    {
        $entries = [];
        foreach (self::NATIONAL as $key => $name) {
            $entries[] = ['key' => $key, 'name' => $name, 'group' => 'national', 'kind' => Funders::PUBLIC, 'opco' => null];
        }
        foreach (self::REGIONS as $key => $name) {
            $entries[] = ['key' => $key, 'name' => $name, 'group' => 'region', 'kind' => Funders::PUBLIC, 'opco' => null];
        }
        foreach ($this->funders->officialOpcos() as $opco) {
            $entries[] = ['key' => 'opco_'.$opco['key'], 'name' => $opco['label'], 'group' => 'opco', 'kind' => Funders::OPCO, 'opco' => $opco['key']];
        }

        return $entries;
    }

    /**
     * The entries with the id of the funder of the directory that already
     * is one (same name, or one of an official OPCO's names), null otherwise
     * - compared with the funders in memory, no query per entry.
     *
     * @param  list<array{id: string, name: string}>  $funders  Funders::all()
     * @return list<array{key: string, name: string, group: string, kind: string, opco: ?string, present: ?string}>
     */
    public function withPresence(array $funders): array
    {
        return array_map(function (array $entry) use ($funders): array {
            $present = null;
            foreach ($funders as $funder) {
                if ($entry['opco'] !== null
                    ? $this->funders->namesOpco($entry['opco'], $funder['name'])
                    : Funders::comparable($funder['name']) === Funders::comparable($entry['name'])) {
                    $present = $funder['id'];
                    break;
                }
            }

            return [...$entry, 'present' => $present];
        }, $this->entries());
    }

    /**
     * Adds the ticked entries to the directory: each one's fiche found or
     * created (Funders::ensure, never a duplicate), then its initial rules
     * when it has none. Journaled « finance.funders.prefilled ».
     *
     * @param  list<string>  $keys
     * @return array{created: int, existing: int}
     *
     * @throws \InvalidArgumentException no active funder type
     */
    public function prefill(array $keys, User $by): array
    {
        $entries = array_column($this->entries(), null, 'key');
        $created = 0;
        $existing = 0;
        foreach (array_values(array_unique($keys)) as $key) {
            $entry = $entries[$key] ?? null;
            if ($entry === null) {
                continue;
            }
            $fiche = $this->funders->ensure($entry['name'], $entry['kind'], $entry['opco']);
            $this->profiles->initial($fiche['id'], ['pays_directly' => true, 'chorus_pro' => $entry['group'] === 'region' || in_array($key, self::CHORUS, true)], $by);
            $fiche['created'] ? $created++ : $existing++;
        }
        $this->audit->record('finance.funders.prefilled', null, [], ['created' => $created, 'existing' => $existing], $by);

        return ['created' => $created, 'existing' => $existing];
    }
}
