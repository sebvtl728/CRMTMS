<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\Tenancy\TenantUrl;
use Illuminate\Mail\Mailable;

/**
 * « Date limite d'un appel d'offres »: title, consultation, deadline (Paris),
 * days left, documents still missing, link to the appel d'offres. Plain text.
 */
class TenderDeadlineMail extends Mailable
{
    /** Built in the worker, for the organisme of the job: its address, not APP_URL. */
    private readonly string $url;

    public function __construct(
        string $opportunityId,
        public readonly string $title,
        public readonly ?string $reference,
        public readonly string $deadline,
        public readonly int $days,
        public readonly int $missing,
    ) {
        $this->url = TenantUrl::route('crm.opportunities.show', ['opportunity' => $opportunityId]);
    }

    public function build(): self
    {
        $when = $this->days === 0 ? 'aujourd\'hui' : ($this->days === 1 ? 'demain' : "dans {$this->days} jours");
        $lines = [
            "La date limite de dépôt de l'appel d'offres « {$this->title} » est {$when}.",
            '',
            'Consultation : '.($this->reference ?? '-'),
            'Date limite : '.$this->deadline,
            'Pièces non fournies : '.$this->missing,
            '',
            'Voir l\'appel d\'offres : '.$this->url,
        ];

        return $this->subject("Appel d'offres : date limite {$when}")->text('mail.plain-text', ['text' => implode("\n", $lines)]);
    }
}
