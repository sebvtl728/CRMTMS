<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Documents\DocumentIssuer;
use App\Modules\Documents\Texts\DocumentType;
use App\Modules\Sessions\Archive\SessionArchive;
use App\Modules\Sessions\Attendance\Attendance;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use App\Modules\Sessions\Attendance\AttendanceProof;
use App\Modules\Sessions\Attendance\Signing\SignedSheet;
use App\Modules\Sessions\Gdpr\EnrolmentAnonymisation;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\ArchiveFamily;
use App\Modules\Sessions\Public\ArchiveFile;
use App\Modules\Sessions\Public\ArchivePieces;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Documents/Support/documents.php';

beforeEach(function () {
    fakeImportDisk();
    plSetUp();
    docGotenberg();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00', 'Europe/Paris'));
});

/** @return array<string, array<string, mixed>> the families of the panel, by key */
function saFamilies(string $sessionId): array
{
    return collect(test()->getJson("/sessions/{$sessionId}/archive")->assertOk()->json('families'))->keyBy('key')->all();
}

/** @return array<string, string> entry => content of the archive just asked for */
function saDownload(string $sessionId, bool $withProofs = false): array
{
    $archive = test()->postJson("/sessions/{$sessionId}/archive", ['with_proofs' => $withProofs])->assertStatus(202)->json('archive');
    expect($archive['status'])->toBe('ready');
    $response = test()->get("/sessions/{$sessionId}/archive/{$archive['id']}")->assertOk();
    $path = (string) tempnam(sys_get_temp_dir(), 'sa-');
    file_put_contents($path, $response->streamedContent());
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
    }
    $zip->close();
    unlink($path);

    return $entries;
}

/** A signed sheet of November 2026 for $sessionId, whose archived bytes are $bytes. */
function saSheet(string $sessionId, string $bytes = '%PDF-1.7 feuille signée'): SignedSheet
{
    $path = 'tenants/'.tenant()->id.'/attendance_sheets/'.$sessionId.'/novembre.pdf';
    Storage::disk('local')->put($path, $bytes);

    return SignedSheet::query()->create(['training_session_id' => $sessionId, 'month' => '2026-11-01', 'path' => $path, 'pdf_sha256' => hash('sha256', $bytes)]);
}

it('lists the pieces of a finished session, present, missing or not applicable', function () {
    $x = docFinishedSession();
    $this->actingAs(admin(twoFactor: true));

    $families = saFamilies($x['session']->id);
    expect(array_keys($families))->toBe(['programme', 'agreements', 'convocations', 'positioning', 'attendance', 'absences', 'booklets', 'placements', 'surveys', 'attestations', 'certificates', 'trainers', 'complaints'])
        ->and($families['agreements'])->toMatchArray(['state' => 'missing', 'text' => '0 signé sur 1 ; 1 à émettre.', 'href' => '/dossiers/'.$x['dossier']->id])
        ->and($families['convocations'])->toMatchArray(['state' => 'missing', 'text' => '0 envoyée sur 2.', 'href' => '?etape=stagiaires#documents'])
        ->and($families['positioning']['state'])->toBe('outside')
        ->and($families['attendance'])->toMatchArray(['state' => 'missing', 'text' => '1 mois sans feuille signée ; 1 mois à clôturer.', 'indicators' => ['12 - Engagement des bénéficiaires']])
        ->and($families['absences']['state'])->toBe('na')
        ->and($families['placements']['state'])->toBe('na')
        ->and($families['certificates']['indicators'])->toBe([])
        ->and($families['trainers']['state'])->toBe('missing')
        ->and($families['complaints'])->toMatchArray(['state' => 'na', 'href' => null]);

    app(DocumentIssuer::class)->issueForEnrolment(admin(), DocumentType::RealisationCertificate, $x['lea']->id);
    saSheet($x['session']->id);
    AttendanceClosure::query()->create(['training_session_id' => $x['session']->id, 'month' => '2026-11-01', 'closed_at' => now()]);
    $families = saFamilies($x['session']->id);
    expect($families['certificates'])->toMatchArray(['state' => 'partial', 'text' => '1 émis sur 2.'])
        ->and($families['attendance'])->toMatchArray(['state' => 'present', 'text' => '1 mois clôturé, feuilles signées.']);
});

it('builds a ZIP with its summary, one folder per family, the archived pieces copied as they are', function () {
    $x = docFinishedSession();
    $admin = admin(twoFactor: true);
    $document = app(DocumentIssuer::class)->issueForEnrolment($admin, DocumentType::RealisationCertificate, $x['lea']->id);
    saSheet($x['session']->id);
    $this->actingAs($admin);

    $entries = saDownload($x['session']->id);
    $html = docSentHtml();
    expect(array_keys($entries))->toContain('sommaire.pdf', '01-programme/Programme de formation.pdf', '05-emargement/Feuille signée 2026-11.pdf')
        ->and($entries['05-emargement/Feuille signée 2026-11.pdf'])->toBe('%PDF-1.7 feuille signée')
        ->and(collect($entries)->keys()->first(fn ($n) => str_starts_with($n, '11-certificats-realisation/') && str_contains($n, $document->number)))->not->toBeNull()
        ->and($html)->toContain('Ce qui manque', 'Conventions et contrats', 'Manquant', 'Durand', 'Petit', 'copie vérifiée de l&#039;archive', 'édité le jour de l&#039;export',
            '9 - Conditions de déroulement', 'ne vaut pas avis de conformité')
        ->and($html)->not->toContain('garanti');

    // Asked and downloaded: both journaled, naming nobody.
    $logs = AuditLog::query()->whereIn('event', ['sessions.archive.requested', 'sessions.archive.downloaded'])->get();
    expect($logs->pluck('event')->sort()->values()->all())->toBe(['sessions.archive.downloaded', 'sessions.archive.requested'])
        ->and($logs->every(fn ($l) => $l->user_id === $admin->id))->toBeTrue()
        ->and(json_encode($logs->toArray(), JSON_UNESCAPED_UNICODE))->not->toContain('Durand');
});

it('names an altered or lost piece in the summary and still delivers the rest', function () {
    $x = docFinishedSession();
    $sheet = saSheet($x['session']->id);
    Storage::disk('local')->put($sheet->path, 'altérée');
    ArchivePieces::register('test.lost', fn () => [new ArchiveFamily('test', 'Essai', '99-essai', [], 'present', 'Essai.', null, fn () => [ArchiveFile::stored('perdu.pdf', '../../secret', null)])]);
    $this->actingAs(admin(twoFactor: true));

    $entries = saDownload($x['session']->id);
    expect(array_keys($entries))->toContain('sommaire.pdf', '01-programme/Programme de formation.pdf')
        ->not->toContain('05-emargement/Feuille signée 2026-11.pdf')->not->toContain('99-essai/perdu.pdf')
        ->and(docSentHtml())->toContain('Feuille signée 2026-11.pdf', 'introuvable ou modifié depuis son archivage, absent de l\'archive');
});

it('keeps the files of two trainees of the same name apart', function () {
    $x = docFinishedSession();
    ArchivePieces::register('test.twins', fn () => [new ArchiveFamily('twins', 'Essai', '99-essai', [], 'present', 'Essai.', null, fn () => [
        ArchiveFile::generated('Léa Durand.pdf', fn () => 'un'), ArchiveFile::generated('Léa Durand.pdf', fn () => 'deux'), ArchiveFile::generated('a/b\\c.pdf', fn () => 'trois'),
    ])]);
    $this->actingAs(admin(twoFactor: true));

    $entries = saDownload($x['session']->id);
    expect($entries['99-essai/Léa Durand.pdf'])->toBe('un')->and($entries['99-essai/Léa Durand (2).pdf'])->toBe('deux')->and($entries['99-essai/a_b_c.pdf'])->toBe('trois');
});

it('joins the proofs of absence only when asked for, and to who manages the attendance', function () {
    $x = docFinishedSession();
    $seance = Seance::query()->where('training_session_id', $x['session']->id)->orderBy('date')->firstOrFail();
    Attendance::query()->create(['seance_id' => $seance->id, 'enrolment_id' => $x['lea']->id, 'status' => Attendance::EXCUSED, 'minutes' => 0]);
    $path = 'tenants/'.tenant()->id.'/attendance_proofs/arret.pdf';
    Storage::disk('local')->put($path, 'arrêt de travail');
    AttendanceProof::query()->create(['seance_id' => $seance->id, 'enrolment_id' => $x['lea']->id, 'path' => $path, 'original_name' => 'arret.pdf', 'size_bytes' => 18, 'mime' => 'application/pdf']);
    $this->actingAs(admin(twoFactor: true));

    expect(saFamilies($x['session']->id)['absences'])->toMatchArray(['state' => 'present', 'optional' => true]);
    $proofs = fn (array $entries) => array_values(array_filter(array_keys($entries), fn ($n) => str_starts_with($n, '06-absences/')));
    expect($proofs(saDownload($x['session']->id)))->toBe([])->and(docSentHtml())->toContain('Justificatifs non joints')
        ->and($proofs(saDownload($x['session']->id, withProofs: true)))->toHaveCount(1);

    $this->actingAs(l2User(['sessions.sessions.view' => null, 'sessions.archive.export' => null]));
    expect(saFamilies($x['session']->id)['absences'])->toMatchArray(['state' => 'hidden', 'optional' => false])
        ->and(saFamilies($x['session']->id)['agreements']['state'])->toBe('hidden')
        ->and(saFamilies($x['session']->id)['complaints']['state'])->toBe('hidden')
        ->and($proofs(saDownload($x['session']->id, withProofs: true)))->toBe([]);
});

it('is offered from the last day, never for a cancelled session', function () {
    $x = docFinishedSession();
    $this->actingAs($admin = admin(twoFactor: true));

    $this->travelTo(CarbonImmutable::parse('2026-11-03 10:00', 'Europe/Paris'));
    $this->getJson("/sessions/{$x['session']->id}/archive")->assertOk()->assertJson(['opens_on' => '2026-11-04', 'families' => [], 'archive' => null]);
    $this->postJson("/sessions/{$x['session']->id}/archive")->assertStatus(409);
    $this->travelTo(CarbonImmutable::parse('2026-11-04 10:00', 'Europe/Paris'));
    $this->flushSession(); // the idle time ran out
    $this->actingAs($admin);
    $this->getJson("/sessions/{$x['session']->id}/archive")->assertJson(['opens_on' => null]);

    DB::table('training_sessions')->where('id', $x['session']->id)->update(['status' => 'cancelled', 'cancelled_on' => '2026-11-04',
        'cancel_reason_id' => ReferenceItem::query()->where('list', ReferenceList::CancelReason)->firstOrFail()->id]);
    $this->postJson("/sessions/{$x['session']->id}/archive")->assertStatus(409);
    $this->get("/sessions/{$x['session']->id}")->assertInertia(fn (Assert $p) => $p->where('archive_panel', false));
});

it('works for a session without trainee', function () {
    $session = l2Session(null, ['starts_on' => '2026-11-02', 'ends_on' => '2026-11-02']);
    $this->actingAs(admin(twoFactor: true));

    expect(saFamilies($session->id)['convocations'])->toMatchArray(['state' => 'na', 'text' => 'Aucun stagiaire inscrit.'])
        ->and(array_keys(saDownload($session->id)))->toContain('sommaire.pdf');
});

it('gives the archive only to who asked for it, while they still have the right', function () {
    $x = docFinishedSession();
    $user = l2User(['sessions.sessions.view' => null, 'sessions.archive.export' => null]);
    $archive = $this->actingAs($user)->postJson("/sessions/{$x['session']->id}/archive")->json('archive');
    $url = "/sessions/{$x['session']->id}/archive/{$archive['id']}";

    $this->get($url)->assertOk();
    $this->actingAs(admin(twoFactor: true))->get($url)->assertNotFound();
    $this->actingAs(chargeRelations())->get($url)->assertForbidden();
    $this->getJson("/sessions/{$x['session']->id}/archive")->assertForbidden();

    // A scope that no longer reaches the session.
    $own = l2User(['sessions.sessions.view' => null, 'sessions.archive.export' => AccessScope::Own]);
    $this->actingAs($own)->getJson("/sessions/{$x['session']->id}/archive")->assertNotFound();

    Storage::disk('local')->put(SessionArchive::query()->findOrFail($archive['id'])->path, 'altérée');
    $this->actingAs($user)->get($url)->assertStatus(410);
});

it('keeps one archive per person, deletes it after seven days and when a trainee is anonymised', function () {
    $x = docFinishedSession();
    $this->actingAs($admin = admin(twoFactor: true));
    saDownload($x['session']->id);
    $first = SessionArchive::query()->sole();
    saDownload($x['session']->id);
    $second = SessionArchive::query()->sole();
    expect($second->id)->not->toBe($first->id)->and(Storage::disk('local')->exists($first->path))->toBeFalse()->and(Storage::disk('local')->exists($second->path))->toBeTrue();

    $this->travel(6)->days();
    $this->artisan('tms:sessions:purge-archives')->assertSuccessful();
    expect(SessionArchive::query()->count())->toBe(1);
    $this->travel(2)->days();
    $this->flushSession();
    $this->actingAs($admin)->get("/sessions/{$x['session']->id}/archive/{$second->id}")->assertNotFound();
    $this->artisan('tms:sessions:purge-archives')->assertSuccessful();
    expect(SessionArchive::query()->count())->toBe(0)->and(Storage::disk('local')->exists($second->path))->toBeFalse();

    saDownload($x['session']->id);
    $third = SessionArchive::query()->sole();
    EnrolmentAnonymisation::scrub([$x['lea']->person_id]);
    expect(SessionArchive::query()->count())->toBe(0)->and(Storage::disk('local')->exists($third->path))->toBeFalse();
});

it('says so when the summary cannot be rendered', function () {
    $x = docFinishedSession();
    Http::swap(new Factory);
    Http::fake(['gotenberg:3000/*' => Http::response('down', 500)]);
    $this->actingAs(admin(twoFactor: true));

    $archive = $this->postJson("/sessions/{$x['session']->id}/archive")->assertStatus(202)->json('archive');
    expect($archive['status'])->toBe('failed');
    $this->get("/sessions/{$x['session']->id}/archive/{$archive['id']}")->assertNotFound();
});

it('checks the pieces in a number of queries independent of the trainees', function () {
    $x = docFinishedSession();
    $this->actingAs(admin(twoFactor: true));
    $count = function () use ($x): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        saFamilies($x['session']->id);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $count(); // warms the caches
    $few = $count();
    foreach (['Roux', 'Blanc', 'Noir', 'Vert', 'Gris'] as $name) {
        l2Enrol($x['dossier'], $x['session'], makePerson($name, ['first_name' => 'Alex']));
    }
    expect($count())->toBe($few);
});
