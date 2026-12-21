<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingModule;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Documents\PdfRenderer;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Permissions as CrmPermissions;
use App\Modules\Crm\Public\SessionQuotes;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuotePdf;
use App\Modules\Crm\Quotes\QuoteTransitions;
use App\Modules\Crm\Quotes\QuoteWriter;
use App\Modules\Sessions\Modules\SessionModule;
use App\Modules\Sessions\Modules\SessionModules;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\RecordingPdfRenderer;

require_once __DIR__.'/../../Sessions/Support/lot2a.php';
require_once __DIR__.'/../../Sessions/Support/planning.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    Mail::fake();
    $this->renderer = new RecordingPdfRenderer;
    app()->instance(PdfRenderer::class, $this->renderer);
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
    $this->company = Company::factory()->default()->create(['name' => 'CAP FORMATION', 'quote_prefix' => 'CF', 'quote_terms' => 'Article 1.']);
    $this->client = Organisation::query()->create(['name' => 'Le Bistrot']);
});

/** A training of two modules and its session of 7–9 December, one séance on each (none when $planned is false). */
function qsSession(string $title = 'HACCP', bool $planned = true, array $overrides = []): TrainingSession
{
    $training = Training::query()->where('title', $title)->first();
    if ($training === null) {
        $training = l2Training($title);
        TrainingModule::query()->create(['training_id' => $training->id, 'position' => 0, 'title' => 'Les bases', 'duration_hours' => '7.00']);
        TrainingModule::query()->create(['training_id' => $training->id, 'position' => 1, 'title' => 'Plan de nettoyage', 'duration_hours' => '7.00']);
    }
    $session = l2Session($training, $overrides);
    if ($planned) {
        $days = ['2026-12-08', '2026-12-07'];
        foreach (SessionModule::query()->where('training_session_id', $session->id)->orderByDesc('position')->get() as $i => $module) {
            app(SessionModules::class)->switchMode($module, 'seances');
            plSeance($module->refresh(), $days[$i], '09:00', '12:30', ['place_text' => 'Salle Lérins']);
        }
    }

    return $session->refresh();
}

/** @return array<string, mixed> */
function qsLine(TrainingSession $session, array $overrides = []): array
{
    return [
        'training_id' => $session->training_id, 'training_session_id' => $session->id, 'label' => 'Formation', 'description' => null, 'quantity' => '1.00',
        'unit' => 'stagiaire', 'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00', ...$overrides,
    ];
}

function qsCancel(TrainingSession $session): void
{
    DB::table('training_sessions')->where('id', $session->id)->update(['status' => 'cancelled', 'cancelled_on' => '2026-11-14',
        'cancel_reason_id' => ReferenceItem::query()->where('list', ReferenceList::CancelReason->value)->value('id')]);
}

/** Writes quotes and sees every session. */
function qsUser(): User
{
    return userWithPermissions([CrmPermissions::OPPORTUNITIES_VIEW, CrmPermissions::QUOTES_VIEW, CrmPermissions::QUOTES_UPDATE, SessionsPermissions::SESSIONS_VIEW]);
}

it('joins the planning of the chosen session after the programme, with its séances in order and its placements', function () {
    $session = qsSession();
    PlacementPeriod::query()->create(['training_session_id' => $session->id, 'label' => 'Stage 1', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-09']);
    $quote = makeQuote(makeOpportunity($this->client), $this->company, [qsLine($session), qsLine($session)]);

    app(QuotePdf::class)->render($quote);

    // Once per session, before the terms.
    expect($this->renderer->merges)->toBe([['devis', 'programme:HACCP', "planning:{$session->number}", 'cgv']]);
    $planning = (string) $this->renderer->htmlOf("planning:{$session->number}");
    expect($planning)->toContain('07/12/2026')->toContain('09:00')->toContain('12:30')->toContain('Salle Lérins')->toContain('Les bases')->toContain('Plan de nettoyage')
        ->toContain('Stage 1')->toContain('Planning prévisionnel')
        ->and(strpos($planning, '07/12/2026'))->toBeLessThan(strpos($planning, '08/12/2026'))
        ->and((string) $this->renderer->htmlOf('devis'))->toContain('Session du 07/12/2026 au 09/12/2026');
});

it('never names a module hidden on the quote, and joins nothing for a session without séance', function () {
    $session = qsSession();
    $hidden = TrainingModule::query()->where('title', 'Plan de nettoyage')->sole()->id;
    app(QuotePdf::class)->render(makeQuote(makeOpportunity($this->client), $this->company, [qsLine($session, ['hidden_modules' => [$hidden]])]));
    expect((string) $this->renderer->htmlOf("planning:{$session->number}"))->toContain('Les bases')->not->toContain('Plan de nettoyage')->toContain('08/12/2026');

    $empty = qsSession('Hygiène', false);
    app(QuotePdf::class)->render(makeQuote(makeOpportunity($this->client), $this->company, [qsLine($empty)]));
    expect(end($this->renderer->merges))->toBe(['devis', 'programme:Hygiène', 'cgv']);
});

it('groups the séances of a day in the same module, and drops an empty place column', function () {
    $session = qsSession('HACCP', false);
    $module = plModule($session);
    plSeance($module, '2026-12-07', '13:30', '17:00');
    plSeance($module, '2026-12-07', '09:00', '12:30');
    app(QuotePdf::class)->render(makeQuote(makeOpportunity($this->client), $this->company, [qsLine($session)]));

    expect((string) $this->renderer->htmlOf("planning:{$session->number}"))->toContain('09:00 - 12:30, 13:30 - 17:00')->not->toContain('<th>Lieu</th>');
});

it('leaves cancelled séances out', function () {
    $session = qsSession();
    DB::table('seances')->where('training_session_id', $session->id)->where('date', '2026-12-08')->update(['status' => 'cancelled']);
    app(QuotePdf::class)->render(makeQuote(makeOpportunity($this->client), $this->company, [qsLine($session)]));

    expect((string) $this->renderer->htmlOf("planning:{$session->number}"))->toContain('07/12/2026')->not->toContain('08/12/2026');
});

it('offers the coming sessions of each training, never the one of another client', function () {
    $other = Organisation::query()->create(['name' => 'Concurrent SA']);
    $open = qsSession();
    $empty = qsSession('HACCP', false, ['starts_on' => '2027-01-11', 'ends_on' => '2027-01-12']);
    $mine = qsSession('HACCP', false, ['kind' => 'intra', 'organisation_id' => $this->client->id, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-02']);
    qsSession('HACCP', false, ['kind' => 'intra', 'organisation_id' => $other->id]);
    qsSession('HACCP', false, ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-02']);
    qsCancel(qsSession('HACCP', false));
    $opportunity = makeOpportunity($this->client);

    $this->actingAs(qsUser())->get("/crm/opportunities/{$opportunity->id}/quotes/create")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('options.training', function ($all) use ($open, $empty, $mine): bool {
            $sessions = collect($all)->firstWhere('title', 'HACCP')['sessions'];

            return collect($sessions)->pluck('value')->all() === [$open->id, $empty->id, $mine->id]
                && $sessions[0]['starts_on'] === '2026-12-07' && $sessions[0]['planned'] === true && $sessions[1]['planned'] === false;
        }));

    // Without the right to see sessions: none.
    $this->actingAs(userWithPermissions([CrmPermissions::OPPORTUNITIES_VIEW, CrmPermissions::QUOTES_VIEW, CrmPermissions::QUOTES_UPDATE]))
        ->get("/crm/opportunities/{$opportunity->id}/quotes/create")->assertInertia(fn (Assert $p) => $p
        ->where('options.training', fn ($all) => count(collect($all)->firstWhere('title', 'HACCP')['sessions']) === 0));
});

it('stores the session with its own dates and refuses one that is not offered', function () {
    $session = qsSession();
    $foreign = qsSession('HACCP', false, ['kind' => 'intra', 'organisation_id' => Organisation::query()->create(['name' => 'Concurrent SA'])->id]);
    $otherTraining = qsSession('Hygiène', false);
    $this->actingAs(qsUser());
    $opportunity = makeOpportunity($this->client);
    $line = fn (string $id) => quoteLine(['training_id' => $session->training_id, 'training_session_id' => $id, 'session_start_on' => '2027-03-01', 'session_end_on' => '2027-03-02']);

    foreach ([$foreign->id, $otherTraining->id, 'nimporte'] as $id) {
        $this->post('/crm/quotes', quotePayload($opportunity, $this->company, [$line($id)]))
            ->assertSessionHasErrors(['lines.0.training_session_id' => 'Choisissez une session de la liste.']);
    }
    $this->post('/crm/quotes', quotePayload($opportunity, $this->company, [$line($session->id)]))->assertSessionHasNoErrors();

    $quote = Quote::query()->sole();
    $stored = $quote->lines()->sole();
    expect($stored->training_session_id)->toBe($session->id)
        ->and($stored->session_start_on?->toDateString())->toBe('2026-12-07')
        ->and($stored->session_end_on?->toDateString())->toBe('2026-12-09');
    $this->get("/crm/quotes/{$quote->id}/edit")->assertInertia(fn (Assert $p) => $p->where('quote.lines.0.training_session_id', $session->id));
    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $p) => $p
        ->where('quote.lines.0.session.number', $session->number)->where('quote.lines.0.session.planned', true));
});

it('follows the session while it is a draft, freezes its dates when sent, and refuses to send a cancelled session', function () {
    $session = qsSession();
    $quote = sendableQuote('Étude');
    $write = fn () => app(QuoteWriter::class)->update($quote->refresh(), [
        'contact_person_id' => $quote->contact_person_id, 'issued_on' => '2026-11-14', 'valid_until' => '2026-12-14', 'notes' => null, 'lines' => [qsLine($session)],
    ]);
    $write();
    DB::table('training_sessions')->where('id', $session->id)->update(['ends_on' => '2026-12-11']);
    expect(app(QuotePdf::class)->html($quote->refresh()))->toContain('Session du 07/12/2026 au 11/12/2026');

    qsCancel($session);
    expect(QuoteTransitions::sendBlocker($quote->refresh()))->toBe("La session {$session->number} de ce devis est annulée ou supprimée : modifiez le devis pour en choisir une autre.")
        ->and(fn () => app(QuoteTransitions::class)->send($quote, quoteMessage()))->toThrow(UserFacingHttpException::class);

    DB::table('training_sessions')->where('id', $session->id)->update(['status' => 'planned', 'cancel_reason_id' => null, 'cancelled_on' => null]);
    $this->actingAs(chargeRelations())->post("/crm/quotes/{$quote->id}/send", quoteMessage())->assertSessionHasNoErrors();
    expect(end($this->renderer->merges))->toContain("planning:{$session->number}")
        ->and($quote->refresh()->lines()->sole()->session_end_on?->toDateString())->toBe('2026-12-11');

    // Sent: later changes of the session say nothing of what was printed.
    DB::table('training_sessions')->where('id', $session->id)->update(['ends_on' => '2026-12-20']);
    expect(app(QuotePdf::class)->html($quote->refresh()))->toContain('au 11/12/2026');
});

it('keeps the session on a new version only while it can still be chosen', function () {
    $session = qsSession();
    $opportunity = makeOpportunity($this->client);
    $quote = makeQuote($opportunity, $this->company, [qsLine($session)]);
    expect(app(QuoteWriter::class)->duplicate($quote, $opportunity)->lines()->sole()->training_session_id)->toBe($session->id);

    qsCancel($session);
    expect(app(QuoteWriter::class)->duplicate($quote, $opportunity)->lines()->sole()->training_session_id)->toBeNull();
});

it('counts the quotes sent with the dates of a session, once each, not the drafts', function () {
    $session = qsSession();
    $quote = makeQuote(makeOpportunity($this->client), $this->company, [qsLine($session), qsLine($session)]);
    expect(SessionQuotes::sent($session->id))->toBe(0);

    DB::table('quotes')->where('id', $quote->id)->update(['status' => 'sent']);
    expect(SessionQuotes::sent($session->id))->toBe(1)->and(SessionQuotes::sent(qsSession('Hygiène', false)->id))->toBe(0);
});
