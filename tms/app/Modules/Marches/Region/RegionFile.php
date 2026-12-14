<?php

namespace App\Modules\Marches\Region;

use Illuminate\Support\Str;

/**
 * The trainee import file of the Région platform (Marchés M6b): the 58
 * titles of the « Format Import Stag v1.1 » sheet to the byte, one line per
 * complete trainee; « ; » separated, never quoted (« ; », CR and LF become a
 * space), Windows-1252 without BOM, CRLF line ends.
 *
 * @phpstan-import-type RegionLine from RegionLines
 */
final class RegionFile
{
    public const HEADER = [
        /*  1 */ 'N° contrat / convention',
        /*  2 */ 'Numéro action',
        /*  3 */ 'NIR / NIA ',
        /*  4 */ "Clé NIR\u{00A0}",
        /*  5 */ 'Civilité',
        /*  6 */ 'Nom d’usage',
        /*  7 */ 'Nom de naissance',
        /*  8 */ 'Prénom',
        /*  9 */ 'Date de naissance',
        /* 10 */ 'Nationalité',
        /* 11 */ 'Adresse - N° voie',
        /* 12 */ 'Adresse - Extension voie',
        /* 13 */ 'Adresse - Type de voie',
        /* 14 */ 'Adresse - Libellé de la voie',
        /* 15 */ 'Entrée, Immeuble, Bâtiment, Résidence…',
        /* 16 */ 'Mention spéciale (BP, CS...) - commune géographique',
        /* 17 */ 'Code postal',
        /* 18 */ 'Ville',
        /* 19 */ 'Cedex',
        /* 20 */ 'Code INSEE',
        /* 21 */ 'Téléphone portable',
        /* 22 */ 'Téléphone fixe',
        /* 23 */ 'Courriel',
        /* 24 */ 'Autres informations',
        /* 25 */ 'Type de prescripteur',
        /* 26 */ 'Département du prescripteur',
        /* 27 */ 'Prescripteur',
        /* 28 */ 'Objectif général ',
        /* 29 */ 'Situation professionnelle',
        /* 30 */ 'Inscrit à France Travail (O/N)',
        /* 31 */ 'Date d’inscription à France Travail',
        /* 32 */ 'Identifiant France Travail régional',
        /* 33 */ 'Identifiant France Travail national',
        /* 34 */ 'Code identifiant ALE',
        /* 35 */ 'Bénéficiaire de l\'ARE (O/N)',
        /* 36 */ 'Bénéficiaire autre allocation (CTAC, …) (O/N)',
        /* 37 */ 'Bénéficiaire du RSA (O/N)',
        /* 38 */ 'Bénéficiaire de l\'AAH (O/N)',
        /* 39 */ 'Bénéficiaire d’une Obligation d’Emploi ',
        /* 40 */ 'Sortant scolaire (moins d\'un an) (O/N)',
        /* 41 */ 'Niveau de fin de scolarité',
        /* 42 */ 'Dernière classe suivie',
        /* 43 */ 'Année de la dernière classe suivie',
        /* 44 */ 'Certification la plus élevée obtenue',
        /* 45 */ 'Niveau de la certification la plus élevée obtenue:',
        /* 46 */ 'Année d\'obtention de la certification',
        /* 47 */ 'Intitulé du dernier emploi occupé',
        /* 48 */ 'Catégorie socioprofessionnalle du dernier emploi',
        /* 49 */ 'Type de contrat de travail',
        /* 50 */ 'Année de fin de contrat',
        /* 51 */ 'Durée du dernier contrat de travail',
        /* 52 */ 'Domaine professionnel de la plus longue expérience',
        /* 53 */ 'Catégorie de public',
        /* 54 */ 'Le stagiaire bénéficie-t-il d\'une rémunération?  (O/N)',
        /* 55 */ 'Type de rémunération',
        /* 56 */ 'Pays de naissance',
        /* 57 */ 'Commune de naissance',
        /* 58 */ 'Régime de protection sociale',
    ];

    /** @param list<RegionLine> $lines */
    public static function write(array $lines): string
    {
        $out = self::row(self::HEADER);
        foreach ($lines as $line) {
            $cells = [];
            for ($column = 1; $column <= count(self::HEADER); $column++) {
                $cells[] = (string) ($line['values'][$column] ?? '');
            }
            $out .= self::row($cells);
        }

        return $out;
    }

    /** @param list<string> $cells */
    private static function row(array $cells): string
    {
        return implode(';', array_map(fn (string $c) => self::encode(preg_replace('/[;\r\n]+/', ' ', $c) ?? ''), $cells))."\r\n";
    }

    /** Windows-1252 bytes; a character the table lacks becomes its ASCII form. */
    private static function encode(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $char) {
            $bytes = mb_convert_encoding($char, 'Windows-1252', 'UTF-8');
            $out .= mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252') === $char ? $bytes : Str::ascii($char);
        }

        return $out;
    }
}
