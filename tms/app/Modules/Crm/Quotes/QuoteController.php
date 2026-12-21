<?php

namespace App\Modules\Crm\Quotes;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Brochures;
use App\Modules\Connectors\Smtp\TenantMailer;
use App\Modules\Core\Companies\LegalMentions;
use App\Modules\Core\Documents\Quantities;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Public\QuoteLinks;
use App\Modules\Crm\Support\FormOptions;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * « Devis » screens: list, fiche, draft form (created from an opportunity),
 * deletion of a draft, new version, PDF. Sending and outcomes:
 * QuoteTransitionController; only a draft is changed (409 otherwise).
 */
class QuoteController extends Controller
{
    public const DOCUMENT_GONE = 'Document supprimé (données anonymisées).';

    public const ARCHIVE_LOST = 'Le PDF archivé est introuvable : contactez l\'administrateur.';

    public function __construct(
        private readonly QuoteWriter $writer,
        private readonly QuoteForm $form,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $filters = QuoteListQuery::filters($request->query());

        return Inertia::render('crm/quotes/index', [
            'quotes' => QuoteListQuery::build($filters, $user)->with(QuoteRows::WITH)->paginate(25)->withQueryString()
                ->through(fn (Quote $q) => QuoteRows::row($q)),
            'filters' => $filters,
            'options' => QuoteListQuery::options(),
            'success_rate' => QuoteSuccessRate::banner($user, $request->query('period'), CarbonImmutable::now(), $filters),
            'can' => ['export' => $user->can(Permissions::EXPORT)],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(Request $request, Opportunity $opportunity): Response
    {
        Gate::authorize('create', [Quote::class, $opportunity]);

        return Inertia::render('crm/quotes/form', $this->form->create($opportunity, $this->user($request)));
    }

    public function store(QuoteRequest $request): RedirectResponse
    {
        $opportunity = $request->opportunity();
        $company = $request->company();
        // Validated: both exist (and the opportunity is visible).
        assert($opportunity !== null && $company !== null);
        Gate::authorize('create', [Quote::class, $opportunity]);

        $quote = $this->writer->create($opportunity, $company, $request->quoteData());

        return to_route('crm.quotes.show', $quote)->with('status', "Devis {$quote->number} créé.");
    }

    public function show(Request $request, Quote $quote, QuotePdf $pdf, Brochures $brochures, QuoteCertifications $certifications, QuoteLineSessions $lineSessions): Response
    {
        $user = $this->user($request);
        Gate::authorize('view', $quote);
        $quote->load([...QuoteRows::WITH, 'opportunity.organisation', 'opportunity.person', 'contact:id,first_name,last_name,deleted_at', 'beneficiaries', 'lines.das']);

        $canUpdate = $user->can('update', $quote);
        // The windows and the send checks read the whole company (the lists above load a few columns).
        $mailQuote = Quote::query()->with('company')->findOrFail($quote->id);
        $delivery = [
            'from' => $mailQuote->company->quote_from_address ?? TenantMailer::sender($mailQuote->company),
            'delivers_nowhere' => TenantMailer::deliversNowhere($mailQuote->company),
        ];
        $replacedBy = $quote->replaced_by_id === null ? null : Quote::query()->find($quote->replaced_by_id, ['id', 'number']);

        $pdfAvailable = $quote->isDraft() || $pdf->archived($quote) !== null;

        $totals = QuoteTotals::compute($quote->lines->map(fn (QuoteLine $l) => new LineInput($l->quantity, $l->unit_price, $l->discount_percent, $l->vat_rate))->all(), $quote->vat_exempt);

        $codes = $certifications->of($quote);
        $lineSessions->follow($quote);
        $chosen = $lineSessions->of($quote);

        return Inertia::render('crm/quotes/show', [
            'quote' => [
                ...QuoteRows::row($quote),
                'contact' => $quote->contact === null ? null : ['id' => $quote->contact->id, 'name' => $quote->contact->fullName()],
                'beneficiaries' => $quote->beneficiaries->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->fullName()])->values()->all(),
                'notes' => $quote->notes,
                'funding_mode' => $quote->fundingMode?->label,
                'vat_exempt' => $quote->vat_exempt,
                'vat_notice' => $quote->vat_exempt ? LegalMentions::vatExemptionNotice($quote->issued_on) : null,
                'sent_at' => $quote->sent_at?->toIso8601String(),
                // The address of the last e-mail (« Envoyé à … » when no contact is set).
                'sent_to' => $quote->sent_at === null ? null : ($quote->email_message['to'] ?? $quote->recipient_snapshot['email'] ?? null),
                'reminded_at' => $quote->reminded_at?->toIso8601String(),
                'accepted_on' => $quote->accepted_on?->toDateString(),
                'refused_on' => $quote->refused_on?->toDateString(),
                'refusal_reason' => $quote->refusal_reason,
                'cancelled_on' => $quote->cancelled_on?->toDateString(),
                'cancel_reason' => $quote->cancelReason?->label,
                'cancel_comment' => $quote->cancel_comment,
                'signed' => $quote->signed_path === null ? null : [
                    'name' => $quote->signed_name,
                    'at' => $quote->signed_at?->toIso8601String(),
                    'url' => route('crm.quotes.signed.show', $quote),
                ],
                'signature' => QuoteSignatures::state($quote),
                'replaced_by' => $replacedBy === null ? null : ['id' => $replacedBy->id, 'number' => $replacedBy->number],
                'email' => $quote->email_status === null ? null : [
                    'status' => $quote->email_status,
                    'error' => $quote->email_error,
                    'sent_at' => $quote->email_sent_at?->toIso8601String(),
                ],
                'created_at' => $quote->created_at?->toIso8601String(),
                'issuer' => QuoteIssuer::of($quote),
                'lines' => $quote->lines->map(fn (QuoteLine $l) => [
                    'id' => $l->id,
                    'training_id' => $l->training_id,
                    'das' => $l->das?->label,
                    'label' => $l->label,
                    'certifications' => $codes[$l->id] ?? [],
                    'description' => $l->description,
                    // planned: its planning is joined to the draft (a sent quote keeps what was joined).
                    'session' => isset($chosen[$l->training_session_id]) ? ['number' => $chosen[$l->training_session_id]['number'], 'planned' => $chosen[$l->training_session_id]['planned']] : null,
                    'session_start_on' => $l->session_start_on?->toDateString(),
                    'session_end_on' => $l->session_end_on?->toDateString(),
                    // Hours typed for the quote only, never the catalogue durations.
                    'modules' => array_map(fn (array $m) => ['title' => $m['title'], 'hours' => $m['hours'], 'hidden' => $m['hidden'] ?? false], $l->modules ?? []),
                    'hours_total' => QuoteLineModules::total($l->modules),
                    'quantity' => $l->quantity,
                    'unit' => $l->unit,
                    'unit_label' => Quantities::unit(QuoteLine::UNITS[$l->unit] ?? $l->unit, (string) $l->quantity),
                    'unit_price' => $l->unit_price,
                    'discount_percent' => $l->discount_percent,
                    'vat_rate' => $l->vat_rate,
                    'total_ht' => $l->total_ht,
                ])->values()->all(),
                // The stored amounts; the breakdown by rate from the same computation.
                'totals' => [
                    'ht' => $quote->total_ht,
                    'vat' => $quote->total_vat,
                    'ttc' => $quote->total_ttc,
                    'vat_by_rate' => array_map(fn (array $r) => [
                        'rate' => $r['rate'],
                        'base' => QuoteTotals::decimal($r['base']),
                        'vat' => QuoteTotals::decimal($r['vat']),
                    ], $totals->vatByRate),
                ],
            ],
            'can' => [
                'update' => $quote->isDraft() && $canUpdate,
                'delete' => $quote->isDraft() && $user->can('delete', $quote),
                'duplicate' => $user->can('duplicate', $quote),
                'send' => $quote->isDraft() && $canUpdate,
                // A reminder or « Renvoyer » attaches the archived PDF.
                'remind' => $quote->isAwaitingAnswer() && ! in_array($quote->email_status, ['pending', 'failed'], true) && $pdfAvailable && $canUpdate,
                'resend' => $quote->status !== QuoteStatus::Cancelled && $quote->email_status === 'failed' && $pdfAvailable && $canUpdate,
                'answer' => $quote->isAwaitingAnswer() && $canUpdate,
                'cancel' => $quote->isCancellable() && $canUpdate,
                // Refused before the cancellation existed: once.
                'requalify' => $quote->isRequalifiable() && $canUpdate,
                'attachSigned' => $quote->status === QuoteStatus::Accepted && $canUpdate,
                // « Bon pour accord » online: a sent quote with its archive.
                'sign' => $quote->isAwaitingAnswer() && $pdfAvailable && $canUpdate,
            ],
            // A sent quote without its archive: no PDF link, no reminder.
            'pdf_available' => $pdfAvailable,
            // Links of other modules (« Créer le dossier »…), on an accepted quote only.
            'links' => $quote->status === QuoteStatus::Accepted ? QuoteLinks::for($quote->id, $user) : [],
            // A draft that cannot be sent as it is (button disabled, reason shown).
            'send_blocked' => $quote->isDraft() ? QuoteTransitions::sendBlocker($mailQuote) : null,
            'vat_regime_changed' => QuoteTransitions::vatRegimeChanged($mailQuote),
            // Brochures proposed in the sending window (those of the lines' trainings and their DAS, once each);
            // for a sent quote, the versions joined to its e-mail.
            'brochure_choices' => $quote->isDraft() ? $brochures->forTrainings($quote->lines->pluck('training_id')->filter()->unique()->values()->all()) : [],
            'brochures_sent' => $quote->isDraft() ? [] : $this->sentBrochures($quote, $brochures),
            // Prefilled windows; a warning when nothing would really leave.
            'send' => $quote->isDraft() ? [...QuoteMail::defaults($mailQuote, QuoteMail::KIND_SEND), ...$delivery] : null,
            'remind' => $quote->isAwaitingAnswer() ? [...QuoteMail::defaults($mailQuote, QuoteMail::KIND_REMIND), ...$delivery] : null,
            'cancel_reasons' => $canUpdate && ($quote->isCancellable() || $quote->isRequalifiable()) ? FormOptions::reference(ReferenceList::QuoteCancelReason) : [],
            // The outcome windows move the opportunity through the stage endpoint.
            'pipeline' => [
                'opportunity_id' => $quote->opportunity_id,
                'open' => $quote->opportunity !== null && $quote->opportunity->won_on === null && $quote->opportunity->lost_on === null,
                'won_stage_id' => OpportunityStage::closingStage('won')?->id,
                'lost_stage_id' => OpportunityStage::closingStage('lost')?->id,
                'loss_reasons' => FormOptions::reference(ReferenceList::LossReason),
            ],
            'propose' => [
                'won' => $request->session()->get('proposeWon'),
                'lost' => (bool) $request->session()->get('proposeLost', false),
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * @return list<array{version_id: string, original_name: string, size: int}>
     */
    private function sentBrochures(Quote $quote, Brochures $brochures): array
    {
        $ids = QuoteBrochure::query()->where('quote_id', $quote->id)->orderBy('position')->pluck('brochure_version_id')->all();

        return array_map(fn (array $v) => ['version_id' => $v['version_id'], 'original_name' => $v['original_name'], 'size' => $v['size']], $brochures->versions($ids));
    }

    /**
     * Brochures to add in the sending window (title search, current versions).
     */
    public function brochureOptions(Request $request, Brochures $brochures): JsonResponse
    {
        $q = $request->query('q');

        return response()->json(['data' => $brochures->options(is_string($q) ? $q : null)]);
    }

    public function edit(Request $request, Quote $quote): Response
    {
        Gate::authorize('update', $quote);
        self::draftOnly($quote);
        $opportunity = $quote->opportunity;
        assert($opportunity !== null);

        return Inertia::render('crm/quotes/form', $this->form->edit($quote, $opportunity, $this->user($request)));
    }

    public function update(QuoteRequest $request, Quote $quote): RedirectResponse
    {
        Gate::authorize('update', $quote);
        self::draftOnly($quote);

        $this->writer->update($quote, $request->quoteData());

        return to_route('crm.quotes.show', $quote)->with('status', 'Devis enregistré.');
    }

    public function destroy(Quote $quote): RedirectResponse
    {
        Gate::authorize('delete', $quote);
        if (! $quote->isDraft()) {
            throw new UserFacingHttpException(409, 'Seul un brouillon se supprime : un devis envoyé reste dans l\'historique.');
        }

        DB::transaction(fn () => $quote->delete());

        return to_route('crm.opportunities.show', $quote->opportunity_id)->with('status', "Devis {$quote->number} supprimé.");
    }

    /**
     * A new version: a draft copy with a new number; a sent quote is then
     * refused as replaced by it (QuoteTransitions::newVersion).
     */
    public function duplicate(Quote $quote, QuoteTransitions $transitions): RedirectResponse
    {
        Gate::authorize('duplicate', $quote);
        // The source is then refused as replaced: that is a change of it.
        if ($quote->isAwaitingAnswer() || $quote->status === QuoteStatus::Expired) {
            Gate::authorize('update', $quote);
        }
        $opportunity = $quote->opportunity;
        assert($opportunity !== null);

        $copy = $transitions->newVersion($quote, $this->writer, $opportunity);

        return to_route('crm.quotes.show', $copy)->with('status', "Nouvelle version créée : devis {$copy->number}.");
    }

    /**
     * The archived PDF of a sent quote, else (a draft) a preview rendered on
     * the fly with a watermark. Shown in the browser, never cached. A sent
     * quote without its archive (purged by the anonymisation, or lost)
     * answers 410: it is never rendered again with today's data.
     */
    public function pdf(Quote $quote, QuotePdf $pdf): StreamedResponse
    {
        Gate::authorize('view', $quote);

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.QuotePdf::fileName($quote).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $archived = $pdf->archived($quote);
        if ($archived !== null) {
            $disk = Storage::disk(TenantStorage::DISK);

            return response()->stream(function () use ($disk, $archived): void {
                $stream = $disk->readStream($archived);
                if (is_resource($stream)) {
                    fpassthru($stream);
                    fclose($stream);
                }
            }, 200, [...$headers, 'Content-Length' => (string) $disk->size($archived)]);
        }

        // A sent quote is only ever served from its archive: never rendered
        // again with today's company or fiches. Purged by the anonymisation
        // (pdf_path cleared), or lost (warned: it should be there).
        if (! $quote->isDraft()) {
            if ($quote->pdf_path !== null) {
                Log::warning('Archive PDF du devis introuvable', ['quote_id' => $quote->id]);

                throw new UserFacingHttpException(410, self::ARCHIVE_LOST);
            }

            throw new UserFacingHttpException(410, self::DOCUMENT_GONE);
        }

        $bytes = $pdf->render($quote);

        return response()->stream(function () use ($bytes): void {
            echo $bytes;
        }, 200, [...$headers, 'Content-Length' => (string) strlen($bytes)]);
    }

    private static function draftOnly(Quote $quote): void
    {
        if (! $quote->isDraft()) {
            throw new UserFacingHttpException(409, 'Un devis envoyé ne se modifie plus.');
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
