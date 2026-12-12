<?php

namespace App\Modules\Marches\Todo;

use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Public\CommitmentInvoices;
use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Billing\Installment;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Orientation\Followups;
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
        TodoSources::register('marches.installments', 'Marchés', 'Échéances de marché à facturer (marchés dont vous êtes responsable)', Permissions::VIEW,
            fn (User $u): int => self::installmentsDue($u),
            fn (User $u): string => '/marches?miens=1');
        TodoSources::register('marches.followups', 'Marchés', 'Suivis à 6 mois de stagiaires de marché à renseigner', Permissions::VIEW,
            fn (User $u): int => count(Followups::pending($u)),
            fn (User $u): string => '/marches/suivis');
    }

    /** The instalments due (today or before, Paris) and not invoiced yet, of the commitments $user is responsible for. */
    public static function installmentsDue(User $user): int
    {
        $today = CarbonImmutable::now('Europe/Paris')->toDateString();
        $due = Installment::query()->join('public_commitments', 'public_commitments.id', '=', 'commitment_installments.commitment_id')
            ->where('public_commitments.responsible_user_id', $user->getKey())->whereNull('public_commitments.deleted_at')
            ->where('commitment_installments.due_on', '<=', $today)
            ->get(['commitment_installments.id', 'commitment_installments.commitment_id']);
        if ($due->isEmpty()) {
            return 0;
        }
        $invoiced = [];
        foreach (CommitmentInvoices::documents($due->pluck('commitment_id')->unique()->values()->all()) as $documents) {
            foreach ($documents as $d) {
                if ($d['kind'] === 'invoice' && $d['status'] !== 'draft' && str_starts_with((string) $d['draft_key'], 'installment:')) {
                    $invoiced[substr((string) $d['draft_key'], 12)] = true;
                }
            }
        }

        return $due->filter(fn (Installment $i) => ! isset($invoiced[$i->id]))->count();
    }
}
