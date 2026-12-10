<?php

namespace App\Modules\Sessions\Trainers;

/**
 * Validation of a trainer (trainers.approval): a freelance trainer added by
 * whoever lacks sessions.trainers.approve is pending until approved or
 * refused; only an approved one may be put on a séance.
 */
enum TrainerApproval: string
{
    case Approved = 'approved';
    case Pending = 'pending';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Validé',
            self::Pending => 'En attente de validation',
            self::Refused => 'Refusé',
        };
    }
}
