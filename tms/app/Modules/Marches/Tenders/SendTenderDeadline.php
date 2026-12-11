<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Opportunities;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mails the responsible of an appel d'offres that its deadline is near.
 * Reads the CURRENT appel d'offres: nothing once closed or without deadline,
 * nor to a deactivated account or one that may no longer see opportunities.
 * Three tries; without a worker (sync queue) a failure is only logged.
 */
class SendTenderDeadline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public string $tenderId, public int $days)
    {
        $this->captureTenant();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(Opportunities $opportunities): void
    {
        $tender = Tender::query()->with('documents')->find($this->tenderId);
        $opportunity = $tender === null ? null : ($opportunities->summaries([$tender->opportunity_id])[$tender->opportunity_id] ?? null);
        if ($tender === null || $tender->deadline_at === null || $opportunity === null || ! $opportunity['open'] || $opportunity['responsible_user_id'] === null) {
            return;
        }
        $responsible = User::query()->find($opportunity['responsible_user_id']);
        if ($responsible === null || ! $responsible->isActive() || ! $responsible->can('crm.opportunities.view')) {
            return;
        }
        $deadline = CarbonImmutable::instance($tender->deadline_at)->setTimezone('Europe/Paris');

        try {
            TenantMailer::for()->to($responsible->email)->send(new TenderDeadlineMail(
                $opportunity['id'], $opportunity['title'], $tender->consultation_ref, $deadline->format('d/m/Y').' à '.$deadline->format('H:i'),
                $this->days, $tender->documents->where('provided', false)->count(),
            ));
        } catch (Throwable $e) {
            if (! $this->job instanceof SyncJob && $this->attempts() < $this->tries) {
                throw $e;
            }
            Log::warning('E-mail « Date limite d\'un appel d\'offres » non envoyé', ['tender_id' => $tender->id, 'exception' => $e::class]);
        }
    }
}
