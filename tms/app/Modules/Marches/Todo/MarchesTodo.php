<?php

namespace App\Modules\Marches\Todo;

use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Permissions;
use Carbon\CarbonImmutable;

/** What Marches declares to « À traiter » (spec M2 § 6): the alerts of the commitments a user is responsible for. */
final class MarchesTodo
{
    public static function register(): void
    {
        TodoSources::register('marches.alerts', 'Marchés', 'Marchés dont vous êtes responsable avec une alerte (dépassement, fin proche)', Permissions::VIEW,
            function (User $u): int {
                $since = CarbonImmutable::now('Europe/Paris')->startOfDay()->subDays(CommitmentAlerts::OVERRUN_GRACE_DAYS);
                $mine = PublicCommitment::query()->where('responsible_user_id', $u->getKey())->where('ends_on', '>=', $since->toDateString())->get();

                return count(array_filter(CommitmentAlerts::for($mine)));
            },
            fn (User $u): string => '/marches?alerte=1&miens=1');
    }
}
