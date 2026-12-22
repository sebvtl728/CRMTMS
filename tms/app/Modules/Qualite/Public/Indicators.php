<?php

namespace App\Modules\Qualite\Public;

use App\Modules\Qualite\Qualiopi\QualiopiReferential;

/** The titles of the indicators of the Qualiopi referential, for the documents of other modules. */
final class Indicators
{
    /** « Référentiel… » the numbers belong to. */
    public static function source(): string
    {
        return QualiopiReferential::DECREE;
    }

    /** « 8 - Positionnement à l'entrée »; the number alone when the referential does not know it. */
    public static function label(int $number): string
    {
        $indicator = QualiopiReferential::indicator($number);

        return $indicator === null ? (string) $number : $number.' - '.$indicator['title'];
    }
}
