<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Core\Tenancy\TenantAwareJob;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Compatibility only, to remove in a later version: a link of the
 * apprenticeship booklet queued before the switch to the follow-up booklet
 * (same class, same payload) is sent by the follow-up booklet, which took
 * it over with the same id and token hash (Sessions SendFollowUpLink then
 * sets its e-mail status). Not taken over yet (the job ran before
 * `tms:booklets:migrate`): its candidature is taken over first. A link
 * that cannot be (candidature without dossier or anonymised) would not
 * open: nothing is sent, the old row is never written.
 */
class SendBookletLink implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(public string $linkId, public string $token)
    {
        $this->captureTenant();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(BookletTakeOver $takeOver): void
    {
        if (FollowUpBooklets::sendTakenOverLink($this->linkId, $this->token)) {
            return;
        }
        $candidatureId = BookletLink::query()->whereKey($this->linkId)->value('candidature_id');
        $candidature = $candidatureId === null ? null : Candidature::query()->find($candidatureId);
        if ($candidature === null || $candidature->dossier_id === null) {
            return;
        }
        $takeOver->candidature($candidature);
        FollowUpBooklets::sendTakenOverLink($this->linkId, $this->token);
    }
}
