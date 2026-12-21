<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicators;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteStatus;
use App\Modules\Crm\Quotes\QuoteSuccessRate;
use App\Modules\Crm\Timeline\Timeline;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
    $this->actingAs(chargeRelations());
});

/**
 * @param  array<string, mixed>  $extra
 */
function cancelQuote(QuoteStatus $status, array $extra = []): Quote
{
    $quote = makeQuote(makeOpportunity(Organisation::query()->firstOrCreate(['name' => 'Le Bistrot'])));
    $quote->forceFill(['status' => $status, 'sent_at' => $status === QuoteStatus::Draft ? null : '2026-11-10 09:00', ...$extra])->save();

    return $quote;
}

/** A quote refused before the cancellation existed (flag set by the migration). */
function oldRefusal(): Quote
{
    return cancelQuote(QuoteStatus::Refused, ['refused_on' => '2026-11-12', 'refusal_reason' => 'Doublon', 'cancellable_refusal' => true]);
}

function quoteCancelReason(string $label = 'Doublon'): string
{
    return crmItem(ReferenceList::QuoteCancelReason, $label)->id;
}

/** « Devis envoyés » of the dashboard, this month. */
function cancelSentCount(User $user): int|float|null
{
    $indicator = Indicators::get('crm.quotes_sent') ?? throw new RuntimeException('No indicator');

    return $indicator->value(DashboardFilters::from(['preset' => 'this_month'], CarbonImmutable::now(), $indicator->tab()), $user)->value;
}

it('cancels a sent, reminded or expired quote with a reason, and leaves the opportunity open', function (QuoteStatus $status) {
    $quote = cancelQuote($status);
    $stage = $quote->opportunity->stage_id;

    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason(), 'cancel_comment' => ' Saisi deux fois '])
        ->assertSessionHasNoErrors()->assertSessionMissing('proposeLost')
        ->assertSessionHas('status', "Devis {$quote->number} annulé.");

    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::Cancelled)
        ->and($quote->cancelled_on->toDateString())->toBe('2026-11-14')
        ->and($quote->cancel_reason_id)->toBe(quoteCancelReason())
        ->and($quote->cancel_comment)->toBe('Saisi deux fois')
        ->and($quote->opportunity->fresh()->stage_id)->toBe($stage)
        ->and($quote->opportunity->fresh()->lost_on)->toBeNull();
    expect(Timeline::for($quote->organisation)->where('type', 'quote')->pluck('title')->first())->toBe("Devis {$quote->number} annulé");

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.cancelled_on', '2026-11-14')->where('quote.cancel_reason', 'Doublon')->where('quote.cancel_comment', 'Saisi deux fois')
        ->where('can.cancel', false)->where('can.requalify', false)->where('can.answer', false));
})->with([QuoteStatus::Sent, QuoteStatus::Reminded, QuoteStatus::Expired]);

it('requires an active reason of the right list', function () {
    $quote = cancelQuote(QuoteStatus::Sent);

    $this->postJson("/crm/quotes/{$quote->id}/cancel", [])
        ->assertStatus(422)->assertJsonValidationErrors(['cancel_reason_id' => 'Le motif d\'annulation est obligatoire.']);
    $this->postJson("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => crmItem(ReferenceList::LossReason, 'Prix')->id])
        ->assertStatus(422)->assertJsonValidationErrors(['cancel_reason_id' => 'Ce motif d\'annulation n\'existe pas.']);
    expect($quote->refresh()->status)->toBe(QuoteStatus::Sent);
});

it('does not cancel a draft, an accepted, a refused or a cancelled quote', function (QuoteStatus $status) {
    $quote = cancelQuote($status, $status === QuoteStatus::Cancelled ? ['cancelled_on' => '2026-11-13', 'cancel_reason_id' => quoteCancelReason('Autre')] : []);

    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason()])->assertStatus(409);
    expect($quote->refresh()->status)->toBe($status);
})->with([QuoteStatus::Draft, QuoteStatus::Accepted, QuoteStatus::Refused, QuoteStatus::Cancelled]);

it('requalifies an old refusal as cancelled once only, journaled, and keeps the refusal', function () {
    $quote = oldRefusal();
    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page->where('can.requalify', true)->where('can.cancel', false));

    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason(), 'cancel_comment' => 'Secret'])->assertSessionHasNoErrors();

    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::Cancelled)
        ->and($quote->refused_on->toDateString())->toBe('2026-11-12')
        ->and($quote->refusal_reason)->toBe('Doublon');

    $log = AuditLog::query()->where('auditable_id', $quote->id)->where('event', 'updated')->whereNotNull('new_values->cancelled_on')->sole();
    expect($log->old_values['status'])->toBe('refused')
        ->and($log->new_values['status'])->toBe('cancelled')
        ->and(json_encode($log->new_values))->not->toContain('Secret');

    // Frozen afterwards.
    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason('Autre')])->assertStatus(409);
    $this->post("/crm/quotes/{$quote->id}/accept", [])->assertStatus(409);
    $this->post("/crm/quotes/{$quote->id}/refuse", [])->assertStatus(409);
    expect($quote->refresh()->cancel_reason_id)->toBe(quoteCancelReason());
});

it('a quote refused from now on stays refused', function () {
    $quote = cancelQuote(QuoteStatus::Sent);
    $this->post("/crm/quotes/{$quote->id}/refuse", [])->assertSessionHasNoErrors();

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page->where('can.requalify', false));
    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason()])->assertStatus(409);
    expect($quote->refresh()->status)->toBe(QuoteStatus::Refused);
});

it('needs the right to change the quote', function () {
    $quote = cancelQuote(QuoteStatus::Sent);
    Gate::before(fn ($user, string $ability, array $args) => $ability === 'update' && ($args[0] ?? null) instanceof Quote ? false : null);

    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason()])->assertForbidden();
    expect($quote->refresh()->status)->toBe(QuoteStatus::Sent);
});

it('a cancelled quote leaves the success rate and the quotes sent of the dashboard', function () {
    cancelQuote(QuoteStatus::Accepted, ['accepted_on' => '2026-11-12']);
    $user = chargeRelations();
    $rate = fn () => QuoteSuccessRate::for($user, CarbonImmutable::parse('2026-11-01', 'Europe/Paris'), CarbonImmutable::parse('2026-11-30', 'Europe/Paris'));
    $old = oldRefusal();
    expect($rate())->toBe(['sent' => 2, 'accepted' => 1, 'rate' => 50.0])
        ->and(cancelSentCount($user))->toBe(2);

    $this->post("/crm/quotes/{$old->id}/cancel", ['cancel_reason_id' => quoteCancelReason()])->assertSessionHasNoErrors();
    expect($rate())->toBe(['sent' => 1, 'accepted' => 1, 'rate' => 100.0])
        ->and(cancelSentCount($user))->toBe(1);

    // Still listed, under its own filter.
    $this->get('/crm/quotes?status=cancelled')->assertInertia(fn (Assert $page) => $page->has('quotes.data', 1)->where('quotes.data.0.id', $old->id));
});

it('a cancelled quote is neither sent again nor replaced by its copy', function () {
    $quote = cancelQuote(QuoteStatus::Sent, ['email_status' => 'failed']);
    $this->post("/crm/quotes/{$quote->id}/cancel", ['cancel_reason_id' => quoteCancelReason()])->assertSessionHasNoErrors();

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page->where('can.resend', false));
    $this->post("/crm/quotes/{$quote->id}/resend")->assertStatus(409);
    $this->post("/crm/quotes/{$quote->id}/duplicate")->assertRedirect();
    expect($quote->refresh()->status)->toBe(QuoteStatus::Cancelled)->and($quote->replaced_by_id)->toBeNull();
});
