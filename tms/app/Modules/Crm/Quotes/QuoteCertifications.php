<?php

namespace App\Modules\Crm\Quotes;

use App\Modules\Catalogue\Trainings;

/**
 * The RNCP and RS codes printed under the training lines of a quote
 * (« RNCP38430 - Commis de cuisine »): read from the catalogue while the
 * quote is a draft, then those stored when it was sent. A quote sent before
 * they were printed has none.
 */
class QuoteCertifications
{
    public function __construct(private readonly Trainings $trainings) {}

    /**
     * @return array<string, list<string>> by line id
     */
    public function of(Quote $quote): array
    {
        $quote->loadMissing('lines');
        if (! $quote->isDraft()) {
            return $quote->lines->mapWithKeys(fn (QuoteLine $l) => [$l->id => $l->certifications ?? []])->all();
        }
        $byTraining = $this->trainings->certifications($quote->lines->pluck('training_id')->filter()->values()->all());

        return $quote->lines->mapWithKeys(fn (QuoteLine $l) => [$l->id => $byTraining[$l->training_id ?? ''] ?? []])->all();
    }

    /** Stores the codes on the lines of a draft being sent, just before its PDF is archived. */
    public function freeze(Quote $quote): void
    {
        $certifications = $this->of($quote);
        foreach ($quote->lines as $line) {
            $line->certifications = $certifications[$line->id] === [] ? null : $certifications[$line->id];
            $line->save();
        }
    }
}
