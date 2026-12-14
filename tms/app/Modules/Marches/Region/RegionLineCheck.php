<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\Identity\Nir;
use Carbon\CarbonImmutable;

/**
 * The checks of the Région platform on a line of the trainee import
 * (notice § 2.6.1 and the table of the added columns), run before the file
 * is made: every error of the platform rejects the line, so a line is
 * complete when no error is left. Pure: no query. Messages never quote a
 * value (the NIR above all).
 */
final class RegionLineCheck
{
    private const PHONE = '/^0\d([ .\-]?\d{2}){4}$/';

    private const DATE = '/^\d{4}-\d{2}-\d{2}$/';

    private const YEAR = '/^\d{4}$/';

    /** @var list<array{column: int, code: ?string, message: string}> */
    private array $errors = [];

    /** @param array<int, string> $values */
    private function __construct(private readonly array $values) {}

    /**
     * @param  array<int, string>  $values  columns 1 to 58, in the format of the file (empty: absent)
     * @param  array{agora: bool, remuneration_open: bool, action_starts_on: ?string, commune_known: bool}  $context
     * @return list<array{column: int, code: ?string, message: string}>
     */
    public static function check(array $values, array $context): array
    {
        $c = new self($values);
        $c->run($context);

        return $c->errors;
    }

    /** @param array{agora: bool, remuneration_open: bool, action_starts_on: ?string, commune_known: bool} $context */
    private function run(array $context): void
    {
        $this->present(1, '101', 'N° contrat / convention');
        if ($this->v(2) === '') {
            $this->add(2, '103', 'Rattachez la session au lot et saisissez son n° d\'action Région.');
        }
        $this->nir($context['agora']);

        if ($this->present(5, '201', 'Civilité') && ! in_array($this->v(5), RegionKeys::CIVILITY, true)) {
            $this->add(5, '202', $this->unknown('Civilité'));
        }
        $this->name(6, ['203', '204', '205'], 'Nom', true);
        $this->name(7, ['206', '207', '208'], 'Nom de naissance', $this->v(5) === RegionKeys::CIVILITY['Mme'] || $context['agora']);
        $this->name(8, ['209', '210', '211'], 'Prénom', true);
        $this->birthDate($context['action_starts_on']);
        if ($this->present(10, '301', 'Nationalité') && ! in_array($this->v(10), ['1', '2', '3'], true)) {
            $this->add(10, '302', $this->unknown('Nationalité'));
        }

        if ($this->v(11) !== '' && preg_match('/^\d{1,5}$/', $this->v(11)) !== 1) {
            $this->add(11, null, 'La valeur du champ Adresse - N° voie doit être numérique (5 chiffres au plus).');
        }
        $this->key(12, null, 'Adresse - Extension voie');
        $this->present(13, null, 'Adresse - Type de voie') && $this->key(13, null, 'Adresse - Type de voie');
        $this->present(14, '303', 'Adresse - Libellé de la voie') && $this->max(14, '304', 'Adresse - Libellé de la voie', 255);
        $this->max(15, '305', 'Entrée, immeuble, bâtiment', 255);
        $this->max(16, '306', 'Mention spéciale', 255);
        $this->present(17, '307', 'Code postal') && $this->format(17, '308', '/^\d{5}$/', 'La valeur du champ Code postal doit contenir 5 chiffres.');
        $this->present(18, '309', 'Ville');
        if ($this->v(19) !== '') {
            $this->format(19, '310', '/^\d+$/', 'La valeur du champ Cedex ne doit contenir que des chiffres.') && $this->max(19, '311', 'Cedex', 5);
        }
        $insee = $this->present(20, '312', 'Code INSEE') && $this->format(20, '313', '/^(\d{5}|2[AB]\d{3})$/', 'La valeur du champ Code INSEE doit contenir 5 chiffres (2A ou 2B pour la Corse).');
        if ($insee && $this->v(17) !== '' && $this->v(18) !== '' && ! $context['commune_known']) {
            $this->add(20, '314', 'Le code INSEE ne correspond pas au code postal et à la ville.');
        }

        $this->present(21, null, 'Téléphone portable') && $this->phone(21, '315', 'Téléphone portable');
        $this->v(22) === '' || $this->phone(22, '316', 'Téléphone fixe');
        if ($this->present(23, null, 'Courriel') && filter_var($this->v(23), FILTER_VALIDATE_EMAIL) === false) {
            $this->add(23, '317', 'La valeur du champ Courriel n\'est pas une adresse e-mail valide.');
        }
        $this->max(24, '318', 'Autres informations', 255);

        $this->prescriber();

        $this->present(28, null, 'Objectif général') && $this->key(28, null, 'Objectif général');
        $this->present(29, '326', 'Situation professionnelle') && $this->key(29, '327', 'Situation professionnelle');
        $this->yesNo(30, ['328', '329'], 'Inscrit à France Travail', true);
        $this->v(31) === '' || $this->format(31, '330', self::DATE, 'La valeur du champ Date d\'inscription à France Travail doit être au format aaaa-mm-jj.');
        $this->max(32, '331', 'Identifiant France Travail régional', 15);
        $this->max(33, '331', 'Identifiant France Travail national', 15);
        $this->max(34, '332', 'Code identifiant ALE', 15);
        $this->yesNo(35, ['333', '334'], 'Bénéficiaire de l\'ARE', true);
        $this->yesNo(36, ['335', '336'], 'Bénéficiaire d\'une autre allocation', true);
        $this->yesNo(37, ['337', '338'], 'Bénéficiaire du RSA', true);
        $this->yesNo(38, ['339', '340'], 'Bénéficiaire de l\'AAH', true);
        $this->present(39, '341', 'Obligation d\'emploi') && $this->key(39, '342', 'Obligation d\'emploi');
        $this->yesNo(40, ['343', '344'], 'Sortant scolaire (moins d\'un an)', true);
        $this->present(41, '345', 'Niveau de fin de scolarité') && $this->key(41, '346', 'Niveau de fin de scolarité');
        $this->present(42, '347', 'Dernière classe suivie') && $this->key(42, '348', 'Dernière classe suivie');
        $this->year(43, '349', 'Année de la dernière classe suivie');
        $this->present(44, '350', 'Certification la plus élevée obtenue') && $this->key(44, '351', 'Certification la plus élevée obtenue');
        $this->present(45, null, 'Niveau de la certification') && $this->key(45, '352', 'Niveau de la certification');
        $this->year(46, '353', 'Année d\'obtention de la certification');
        $this->max(47, '354', 'Intitulé du dernier emploi occupé', 255);
        $this->present(48, '355', 'Catégorie socioprofessionnelle du dernier emploi') && $this->key(48, '356', 'Catégorie socioprofessionnelle du dernier emploi');
        $this->key(49, '357', 'Type de contrat de travail');
        $this->year(50, '358', 'Année de fin de contrat');
        $this->key(51, '359', 'Durée du dernier contrat de travail');
        $this->key(52, '360', 'Domaine professionnel de la plus longue expérience');
        $this->key(53, null, 'Catégorie de public');
        $this->yesNo(54, [null, null], 'Bénéficie d\'une rémunération', $context['remuneration_open']);
        if ($this->v(54) === 'O') {
            $this->present(55, null, 'Type de rémunération') && $this->key(55, null, 'Type de rémunération');
        } else {
            $this->key(55, null, 'Type de rémunération');
        }
        $this->v(56) === '' || $this->format(56, null, '/^\d{3}$/', 'La valeur du champ Pays de naissance doit contenir 3 chiffres.');
        $this->v(57) === '' || $this->format(57, null, '/^(\d{5}|2[AB]\d{3})$/', 'La valeur du champ Commune de naissance doit être un code INSEE.');
        $this->key(58, null, 'Régime de protection sociale');
    }

    private function nir(bool $agora): void
    {
        if ($this->v(3) === '') {
            if ($agora) {
                $this->add(3, null, 'Aucune valeur renseignée pour le champ NIR.');
            }

            return;
        }
        $nir = Nir::parse($this->v(3));
        if ($nir === null || strlen($this->v(3)) !== 13 || Nir::key($nir) !== $this->v(4)) {
            $this->add(3, null, 'Le NIR et sa clé ne sont pas valides.');
        }
    }

    /** @param array{0: string, 1: string, 2: string} $codes presence, digits, size */
    private function name(int $column, array $codes, string $label, bool $required): void
    {
        if ($this->v($column) === '') {
            if ($required) {
                $this->add($column, $codes[0], $this->missing($label));
            }

            return;
        }
        if (preg_match('/\d/', $this->v($column)) === 1) {
            $this->add($column, $codes[1], "La valeur du champ {$label} ne doit pas contenir de chiffres.");
        }
        $this->max($column, $codes[2], $label, 255);
    }

    private function birthDate(?string $actionStartsOn): void
    {
        if (! $this->present(9, '212', 'Date de naissance')
            || ! $this->format(9, '213', self::DATE, 'La valeur du champ Date de naissance doit être au format aaaa-mm-jj.')) {
            return;
        }
        $born = CarbonImmutable::createFromFormat('!Y-m-d', $this->v(9), 'Europe/Paris');
        if ($born === null || $born->format('Y-m-d') !== $this->v(9)) {
            $this->add(9, '213', 'La valeur du champ Date de naissance doit être au format aaaa-mm-jj.');

            return;
        }
        $start = $actionStartsOn === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $actionStartsOn, 'Europe/Paris');
        if ($start === null) {
            return;
        }
        if ($born->addYears(RegionKeys::MIN_AGE)->greaterThan($start)) {
            $this->add(9, '214', 'Stagiaire trop jeune : '.RegionKeys::MIN_AGE.' ans au moins au début de l\'action.');
        } elseif ($born->addYears(RegionKeys::MAX_AGE)->lessThanOrEqualTo($start)) {
            $this->add(9, '215', 'Stagiaire trop âgé : '.RegionKeys::MAX_AGE.' ans au plus au début de l\'action.');
        }
    }

    private function prescriber(): void
    {
        if ($this->v(25) === '') {
            $this->add(25, '319', 'Aucune valeur renseignée pour le champ Type de prescripteur : renseignez le code prescripteur Région de l\'organisation qui a prescrit.');
        } else {
            $this->key(25, '320', 'Type de prescripteur');
        }
        if ($this->v(26) === '') {
            $this->add(26, '321', 'Aucune valeur renseignée pour le champ Département du prescripteur : renseignez le code prescripteur Région de l\'organisation qui a prescrit.');
        } else {
            $this->format(26, '322', '/^(\d{2}|2[AB])$/', 'La valeur du champ Département du prescripteur doit contenir 2 chiffres (2A ou 2B pour la Corse).');
        }
        if ($this->v(25) !== '' && $this->v(25) !== RegionKeys::NO_PRESCRIBER_TYPE) {
            if ($this->v(27) === '') {
                $this->add(27, '323', 'Aucune valeur renseignée pour le champ Prescripteur alors que le type de prescripteur n\'est pas « Aucun ».');
            } else {
                $this->key(27, '324', 'Prescripteur');
            }
        }
    }

    /** @param array{0: ?string, 1: ?string} $codes presence, format */
    private function yesNo(int $column, array $codes, string $label, bool $required): void
    {
        if ($this->v($column) === '') {
            if ($required) {
                $this->add($column, $codes[0], $this->missing($label));
            }

            return;
        }
        if (! in_array($this->v($column), ['O', 'N'], true)) {
            $this->add($column, $codes[1], "La valeur du champ {$label} doit être O ou N.");
        }
    }

    private function year(int $column, string $code, string $label): void
    {
        $this->v($column) === '' || $this->format($column, $code, self::YEAR, "La valeur du champ {$label} doit être au format aaaa.");
    }

    private function phone(int $column, string $code, string $label): bool
    {
        return $this->format($column, $code, self::PHONE,
            "La valeur du champ {$label} doit respecter un des formats suivants : 0123456789, 01 23 45 67 89, 01.23.45.67.89 ou 01-23-45-67-89.");
    }

    private function present(int $column, ?string $code, string $label): bool
    {
        if ($this->v($column) !== '') {
            return true;
        }
        $this->add($column, $code, $this->missing($label));

        return false;
    }

    private function key(int $column, ?string $code, string $label): bool
    {
        if ($this->v($column) !== RegionKeys::UNKEYED) {
            return true;
        }
        $this->add($column, $code, $this->unknown($label));

        return false;
    }

    private function max(int $column, ?string $code, string $label, int $max): bool
    {
        if (mb_strlen($this->v($column)) <= $max) {
            return true;
        }
        $this->add($column, $code, "La valeur du champ {$label} ne doit pas dépasser {$max} caractères.");

        return false;
    }

    private function format(int $column, ?string $code, string $pattern, string $message): bool
    {
        if (preg_match($pattern, $this->v($column)) === 1) {
            return true;
        }
        $this->add($column, $code, $message);

        return false;
    }

    private function missing(string $label): string
    {
        return "Aucune valeur renseignée pour le champ {$label}.";
    }

    private function unknown(string $label): string
    {
        return "La valeur du champ {$label} ne correspond pas à une valeur du référentiel.";
    }

    private function v(int $column): string
    {
        return trim($this->values[$column] ?? '');
    }

    private function add(int $column, ?string $code, string $message): void
    {
        $this->errors[] = ['column' => $column, 'code' => $code, 'message' => $message];
    }
}
