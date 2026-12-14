<?php

namespace App\Modules\Marches\Region;

/** Fixed keys and parameters of the Région trainee import (notice LOCAL TRUST FORPRO SEM v2.1). */
final class RegionKeys
{
    /** Civility: a format mapping, not a list of the organisme. */
    public const CIVILITY = ['M.' => '1', 'Mme' => '2'];

    /** Prescriber type « Aucun » and its department. */
    public const NO_PRESCRIBER_TYPE = '1';

    public const NO_PRESCRIBER_DEPARTMENT = '00';

    /** Public category « Sans objet », the only value delivered. */
    public const DEFAULT_PUBLIC_CATEGORY = '1';

    /** Employment obligation « Oui » (proposed from the RQTH of the candidature). */
    public const BOE_YES = '1';

    /** Written for a value of a list without meta.region_key: blocks the line. */
    public const UNKEYED = '?';

    /** Default parameters AGE_MIN_STAGIAIRE / AGE_MAX_STAGIAIRE of the Région. */
    public const MIN_AGE = 15;

    public const MAX_AGE = 100;
}
