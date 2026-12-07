<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\Pathway;
use App\Modules\Admissions\InfoMeetings\InfoMeetingEntry;
use App\Modules\Admissions\OnlineTests\OnlineAttempt;
use App\Modules\Admissions\OnlineTests\OnlineGrading;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Admissions\OnlineTests\OnlineTestVersion;
use App\Modules\Catalogue\Brochures;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\Platform\TenantProvisioner;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteStatus;
use App\Modules\Documents\Document;
use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Payments\Payment;
use App\Modules\Qualite\Qualiopi\QualityIndicator;
use App\Modules\Qualite\Registers\Complaint;
use App\Modules\Questionnaires\Surveys\SurveyCampaign;
use App\Modules\Questionnaires\Surveys\SurveyResponse;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Attendance\Signing\SlotRows;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriodHost;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\SessionStatus;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Trainers\Trainers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Console\Formatter\OutputFormatter;

beforeEach(function () {
    config(['tms.sandbox' => true, 'tms.demo_password' => null, 'tms.demo_totp_secret' => null]);
    fakeImportDisk();
    fakeQuoteGotenberg();
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Paris'));
    tenant();
});

const DEMO_KEYS = ['admin', 'direction', 'commercial', 'charge', 'assistant', 'responsable_das', 'formateur', 'custom'];

/** Runs the seeder and returns [exit code, output]. */
function demoSeed(array $options = []): array
{
    $code = Artisan::call('tms:demo:seed', $options);

    return [$code, Artisan::output()];
}

/** The password printed once by the seeder (no TMS_DEMO_PASSWORD). */
function printedDemoPassword(string $output): string
{
    expect(preg_match('/Mot de passe des comptes de démonstration[^:]*: (\S+)/u', $output, $m))->toBe(1);

    return $m[1];
}

it('refuses outside a sandbox', function () {
    config(['tms.sandbox' => false]);

    [$code, $output] = demoSeed();

    expect($code)->toBe(1)
        ->and($output)->toContain('Refusé : cette instance n\'est pas un bac à sable.')
        ->and(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(0)
        ->and(Organisation::query()->count())->toBe(0);
});

it('creates one account per system role and a custom role', function () {
    config(['tms.demo_password' => 'mot-de-passe-de-demo', 'tms.demo_totp_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP']);

    [$code, $output] = demoSeed();

    expect($code)->toBe(0)->and($output)->not->toContain('mot-de-passe-de-demo');
    $roles = [
        'admin' => Role::AdminOrganisme, 'direction' => Role::Direction, 'commercial' => Role::Commercial,
        'charge' => Role::ChargeRelations, 'assistant' => Role::Assistant, 'responsable_das' => Role::ResponsableDas,
        'formateur' => Role::Formateur,
    ];
    foreach (DEMO_KEYS as $key) {
        $user = User::query()->where('email', "{$key}@demo.test")->sole();
        expect($user->isActive())->toBeTrue()
            ->and(Hash::check('mot-de-passe-de-demo', (string) $user->password))->toBeTrue();
        if (isset($roles[$key])) {
            expect($user->role()?->name)->toBe($roles[$key]->value);
        }
        expect($user->hasTwoFactorEnabled())->toBe(in_array($key, ['admin', 'direction'], true));
    }
    $admin = User::query()->where('email', 'admin@demo.test')->sole();
    expect($admin->two_factor_secret)->toBe('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');

    $custom = User::query()->where('email', 'custom@demo.test')->sole()->role();
    expect($custom)->toBeInstanceOf(RoleModel::class)
        ->and($custom->system)->toBeFalse()
        ->and($custom->label())->toBe('Chargé d\'accueil')
        ->and($custom->hasPermissionTo('crm.fiches.view'))->toBeTrue();
    expect(Company::query()->count())->toBeGreaterThanOrEqual(2)
        ->and(Company::query()->where('is_default', true)->count())->toBe(1);
});

it('warns when no TOTP secret is given and leaves the 2FA accounts without it', function () {
    [, $output] = demoSeed();

    expect($output)->toContain('Comptes admin et direction sans 2FA : définissez TMS_DEMO_TOTP_SECRET.')
        ->and(User::query()->where('email', 'admin@demo.test')->sole()->hasTwoFactorEnabled())->toBeFalse();
});

it('fills the CRM and the catalogue through their services', function () {
    [$code, $output] = demoSeed();
    expect($code)->toBe(0, $output);

    // Catalogue: 5 trainings, 1 brochure with its PDF.
    expect(app(Trainings::class)->options())->toHaveCount(5)
        ->and(app(Brochures::class)->options())->toHaveCount(1)
        // Objectives are a list of texts (the training form maps over them).
        ->and(Training::query()->pluck('objectives')->every(fn ($o) => is_array($o) && array_is_list($o)))->toBeTrue();

    // CRM: fiches, interlocuteurs, opportunities spread over the pipeline, quotes, actions.
    expect(Organisation::query()->count())->toBe(8)
        // 12 interlocuteurs (the formateur account's trainer record is a person too, made by Sessions).
        ->and(Affiliation::query()->count())->toBe(12)
        ->and(Person::query()->whereIn('id', Affiliation::query()->select('person_id'))->count())->toBe(12);
    $first = Organisation::query()->orderBy('name')->firstOrFail();
    expect(app(Fiches::class)->organisation($first->id))->not->toBeNull();

    expect(Opportunity::query()->count())->toBe(6);
    $outcomes = Opportunity::query()->get()->map(fn (Opportunity $o) => OpportunityStage::outcome(ReferenceItem::query()->findOrFail($o->stage_id)))->countBy()->all();
    expect($outcomes['won'] ?? 0)->toBe(1)->and($outcomes['lost'] ?? 0)->toBe(1)
        ->and(Opportunity::query()->distinct()->count('stage_id'))->toBeGreaterThanOrEqual(5);

    expect(Quote::query()->get()->map(fn (Quote $q) => $q->status)->sortBy(fn (QuoteStatus $s) => $s->value)->values()->all())
        ->toBe([QuoteStatus::Accepted, QuoteStatus::Draft, QuoteStatus::Sent])
        ->and(Quote::query()->whereHas('lines', fn ($q) => $q->whereNotNull('training_id'))->count())->toBe(3);

    expect(Activity::query()->count())->toBe(8);
    $weekStart = CarbonImmutable::now('Europe/Paris')->startOfWeek();
    $meetings = Activity::query()->whereBetween('due_at', [$weekStart, $weekStart->endOfWeek()])->get()
        ->filter(fn (Activity $a) => (ReferenceItem::query()->findOrFail($a->type_id)->meta['planning'] ?? null) === 'meeting');
    expect($meetings)->toHaveCount(2);

    // The Chargé de relations owns the CRM records: his « Ses fiches » screens are full.
    $charge = User::query()->where('email', 'charge@demo.test')->sole()->id;
    expect(Organisation::query()->where('responsible_user_id', '!=', $charge)->count())->toBe(0)
        ->and(Opportunity::query()->where('created_by', '!=', $charge)->count())->toBe(0)
        ->and(Activity::query()->where('responsible_user_id', '!=', $charge)->count())->toBe(0);
});

it('fills admissions, sessions and documents through their services', function () {
    [$code, $output] = demoSeed();
    expect($code)->toBe(0, $output)
        ->and($output)->not->toContain('Admissions :')->not->toContain('Sessions :')->not->toContain('Documents :');

    // Admissions: 3 candidatures, one admitted on the alternance pathway with its contract.
    expect(Candidature::query()->count())->toBe(3);
    $contract = AlternanceContract::query()->sole();
    $alternance = Candidature::query()->findOrFail($contract->candidature_id);
    expect($alternance->pathway)->toBe(Pathway::Alternance)
        ->and($alternance->status)->toBe(CandidatureStatus::Admitted)
        ->and(Candidature::query()->whereNull('training_id')->count())->toBe(0);
    // An information meeting of today with one record to check.
    expect(InfoMeetingEntry::query()->where('status', 'pending')->count())->toBe(1);

    // A published online test, answered by the candidate whose test was sent: its written answer waits for a mark.
    $attempt = OnlineAttempt::query()->sole();
    expect(OnlineTest::query()->sole()->current_version_id)->toBe($attempt->online_test_version_id)
        ->and($attempt->submitted_at)->not->toBeNull()
        ->and(OnlineGrading::grade(OnlineTestVersion::query()->findOrFail($attempt->online_test_version_id)->content, $attempt->answers, $attempt->manual_scores)['pending'])->toHaveCount(1);

    // Sessions: 3 confirmed sessions with séances given to the demo formateur, trainees enrolled.
    $trainer = Trainers::forUser(User::query()->where('email', 'formateur@demo.test')->sole());
    expect($trainer)->not->toBeNull();
    $sessions = TrainingSession::query()->get();
    expect($sessions)->toHaveCount(3)
        ->and($sessions->every(fn (TrainingSession $s) => $s->status === SessionStatus::Confirmed))->toBeTrue();
    foreach ($sessions as $session) {
        $seances = Seance::query()->where('training_session_id', $session->id)->get();
        expect($seances)->not->toBeEmpty()
            ->and($seances->every(fn (Seance $s) => $s->trainer_id === $trainer->id))->toBeTrue()
            ->and(Enrolment::query()->where('training_session_id', $session->id)->count())->toBeGreaterThanOrEqual(1);
    }
    // Attendance of the past month (November), the month closed.
    $lastMonth = CarbonImmutable::now('Europe/Paris')->subMonthNoOverflow()->startOfMonth();
    $pastSeances = Seance::query()->whereBetween('date', [$lastMonth->toDateString(), $lastMonth->endOfMonth()->toDateString()])->pluck('id');
    expect($pastSeances)->not->toBeEmpty()
        ->and(Attendance::query()->whereIn('seance_id', $pastSeances)->count())->toBeGreaterThanOrEqual(2 * $pastSeances->count())
        ->and(AttendanceClosure::query()->where('month', $lastMonth->toDateString())->whereNotNull('closed_at')->count())->toBe(1);
    // The session of the day: its morning signing open, a trainee entering later, a placement period with a host,
    // a training with a centre booklet; the past half-day of the inter session ready for a catch-up.
    $today = CarbonImmutable::now('Europe/Paris')->toDateString();
    $open = SignSlot::query()->where('date', $today)->where('half', SignSlot::MORNING)->sole();
    expect($open->status)->toBe(SignSlot::OPEN)
        ->and(SlotRows::lateEntrants($open))->toHaveCount(1)
        ->and(TrainingSession::query()->findOrFail($open->training_session_id)->training_id)->toBe(Training::query()->where('follow_up_booklet', true)->sole()->id)
        ->and(PlacementPeriodHost::query()->whereIn('placement_period_id', PlacementPeriod::query()->where('training_session_id', $open->training_session_id)->select('id'))->count())->toBe(1)
        ->and(SignSlot::query()->where('date', '<', $today)->where('status', SignSlot::CLOSED)->count())->toBe(1);
    // The dossier of the accepted quote, its trainee on the intra session.
    $accepted = Quote::query()->where('status', QuoteStatus::Accepted)->sole();
    $fromQuote = Dossier::query()->where('quote_id', $accepted->id)->sole();
    expect(Enrolment::query()->where('dossier_id', $fromQuote->id)->count())->toBeGreaterThanOrEqual(1);
    // The custom role sees the sessions.
    expect(User::query()->where('email', 'custom@demo.test')->sole()->role()?->hasPermissionTo('sessions.sessions.view'))->toBeTrue();

    // Documents: the convention of the dossier of the accepted quote.
    expect(Document::query()->where('dossier_id', $fromQuote->id)->where('type', DocumentType::Convention->value)->count())->toBe(1);
});

it('fills finance, questionnaires and qualite through their services', function () {
    [$code, $output] = demoSeed();
    expect($code)->toBe(0, $output)
        ->and($output)->not->toContain('Finance :')->not->toContain('Questionnaires :')->not->toContain('Qualité :');

    // Finance: one validated invoice of the inter dossier (last month, closed), settled by one payment.
    $invoice = Invoice::query()->where('status', InvoiceStatus::Validated)->sole();
    $inter = TrainingSession::query()->where('kind', 'inter')->orderBy('number')->firstOrFail();
    expect($invoice->dossier_id)->toBe(Enrolment::query()->where('training_session_id', $inter->id)->distinct()->sole('dossier_id')->dossier_id)
        ->and($invoice->number)->not->toBeNull()
        ->and($invoice->total_ttc_cents)->toBeGreaterThan(0);
    $payment = Payment::query()->sole();
    expect($payment->allocations()->pluck('invoice_id')->all())->toBe([$invoice->id])
        ->and($payment->amount_cents)->toBe($invoice->total_ttc_cents)
        ->and(Balances::of([$invoice->id])[$invoice->id]['remaining_cents'])->toBe(0);

    // Questionnaires: the hot campaign of the trainees of a session, two answers.
    $campaign = SurveyCampaign::query()->where('kind', SurveyCampaign::HOT)->where('audience', SurveyCampaign::TRAINEE)->sole();
    expect(SurveyResponse::query()->whereIn('invitation_id', $campaign->invitations()->select('id'))->count())->toBe(2);

    // Qualité: two indicators worked on, one complaint.
    expect(QualityIndicator::query()->count())->toBe(2)
        ->and(QualityIndicator::query()->where('status', '!=', 'todo')->count())->toBe(2)
        ->and(Complaint::query()->count())->toBe(1);
});

it('says when the PDF engine is missing and keeps the quotes as drafts', function () {
    config(['documents.gotenberg_url' => 'http://absent:3000']);
    Http::fake(['absent:3000/*' => Http::response('indisponible', 503)]);

    [$code, $output] = demoSeed();

    expect($code)->toBe(0, $output)
        ->and($output)->toContain('moteur PDF indisponible')
        ->and(Quote::query()->count())->toBe(3)
        ->and(Quote::query()->where('status', QuoteStatus::Draft)->count())->toBe(3);
    // No accepted quote: the dossier is made by hand; no convention without the PDF engine.
    expect(Dossier::query()->whereNotNull('quote_id')->count())->toBe(0)
        ->and(Dossier::query()->count())->toBe(3)
        ->and(Document::query()->count())->toBe(0)
        ->and($output)->toContain('Sessions : aucun devis accepté')
        ->and($output)->toContain('Documents : moteur PDF indisponible');
    // No invoice validated (its draft kept), no payment; the other modules are filled.
    expect(Invoice::query()->where('status', InvoiceStatus::Validated)->count())->toBe(0)
        ->and(Invoice::query()->where('status', InvoiceStatus::Draft)->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(0)
        ->and($output)->toContain('Finance : moteur PDF indisponible')
        ->and(SurveyResponse::query()->count())->toBe(2)
        ->and(Complaint::query()->count())->toBe(1);
});

it('is idempotent', function () {
    demoSeed();
    $organisations = Organisation::query()->count();

    [$code, $output] = demoSeed();

    expect($code)->toBe(0)
        ->and($output)->toContain('Jeu de démonstration déjà présent.')
        ->and(Organisation::query()->count())->toBe($organisations)
        ->and(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(8);
});

it('never stores a fixed password', function () {
    $default = tenant();
    [$other] = app(TenantProvisioner::class)->create('Autre organisme', 'autre-demo');

    [$codeA, $outputA] = demoSeed(['--tenant' => $default->slug]);
    [$codeB, $outputB] = demoSeed(['--tenant' => 'autre-demo']);
    expect($codeA)->toBe(0, $outputA)->and($codeB)->toBe(0, $outputB);
    $passwordA = printedDemoPassword($outputA);
    $passwordB = printedDemoPassword($outputB);
    expect(mb_strlen($passwordA))->toBeGreaterThanOrEqual(12)
        ->and($passwordA)->not->toBe($passwordB)
        ->and(substr_count($outputA, $passwordA))->toBe(1);

    $hashIn = fn (Tenant $t): string => (string) app(TenantContext::class)->run($t, fn () => User::query()->where('email', 'commercial@demo.test')->sole()->password);
    expect(Hash::check($passwordA, $hashIn($default)))->toBeTrue()
        ->and(Hash::check($passwordB, $hashIn($default)))->toBeFalse()
        ->and(Hash::check($passwordB, $hashIn($other)))->toBeTrue()
        ->and($hashIn($default))->not->toBe($hashIn($other));
});

it('prints the generated password as stored, even with console markup characters', function () {
    // Str::password may yield `\\<` or `</>`, which the console formatter would eat (about 1 password in 250).
    $formatter = new OutputFormatter(false);
    foreach (['ab\\<cd', 'ab</>cd', 'x<info>y', 'tail\\'] as $password) {
        expect($formatter->format(OutputFormatter::escape($password)))->toBe($password);
    }
    expect(file_get_contents(app_path('Console/Commands/DemoSeed.php')))->toContain('OutputFormatter::escape($context->password)');
});

it('asks which organisme when there are several and none is given', function () {
    app(TenantProvisioner::class)->create('Autre organisme', 'autre-demo');

    [$code, $output] = demoSeed();

    expect($code)->toBe(1)->and($output)->toContain('--tenant');
});

it('runs Core first and each contributor after those it waits for', function () {
    $order = DemoData::order();

    expect($order[0])->toBe('core')
        ->and(array_search('catalogue', $order, true))->toBeLessThan(array_search('crm', $order, true))
        ->and(array_search('crm', $order, true))->toBeLessThan(array_search('admissions', $order, true))
        ->and(array_search('crm', $order, true))->toBeLessThan(array_search('sessions', $order, true))
        ->and(array_search('sessions', $order, true))->toBeLessThan(array_search('documents', $order, true))
        ->and(array_search('sessions', $order, true))->toBeLessThan(array_search('finance', $order, true))
        ->and(array_search('sessions', $order, true))->toBeLessThan(array_search('questionnaires', $order, true))
        ->and(array_search('qualite', $order, true))->not->toBeFalse();
});

it('respects module boundaries: the Core registry names no module', function () {
    foreach (glob(app_path('Modules/Core/Platform/Demo/*.php')) ?: [] as $file) {
        expect(file_get_contents($file))->not->toMatch('/App\\\\Modules\\\\(?!Core\\\\)\w+/');
    }
    expect(glob(app_path('Modules/Core/Platform/Demo/*.php')))->not->toBeEmpty();
});
