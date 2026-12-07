<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Backups\BackupStatus;
use App\Modules\Core\Backups\OpsRequests;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    inTenant();
    $this->ops = sys_get_temp_dir().'/tms-ops-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->ops);
    config(['tms.ops_path' => $this->ops]);
    file_put_contents($this->ops.'/request-key.pem', "-----BEGIN PUBLIC KEY-----\nMIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEA\n-----END PUBLIC KEY-----\n");
    $this->cipher = base64_encode(random_bytes(384));
});

afterEach(fn () => File::deleteDirectory($this->ops));

function confirmedAdmin(): User
{
    return admin(twoFactor: true);
}

function nasForm(array $overrides = []): array
{
    return array_merge([
        'host' => '192.168.1.20',
        'port' => 22,
        'user' => 'tms-backup',
        'folder' => 'tms-backups',
        'password_encrypted' => test()->cipher,
        'accept_new_host_key' => false,
    ], $overrides);
}

function opsJson(string $name): array
{
    return json_decode(file_get_contents(config('tms.ops_path').'/'.$name), true);
}

/** export-status.json + the file in ops/exports, as export-apply.sh leaves them. */
function readyExport(string $by, array $overrides = []): string
{
    $dir = config('tms.ops_path').'/exports';
    File::ensureDirectoryExists($dir);
    $name = 'tms-export-cap-20261206-1000-v0.15.57.tar';
    file_put_contents($dir.'/'.$name, 'export-content');
    file_put_contents(config('tms.ops_path').'/export-status.json', json_encode(array_merge([
        'state' => 'done',
        'message' => "L'export est prêt.",
        'started_at' => now()->subMinutes(3)->toIso8601String(),
        'finished_at' => now()->subMinute()->toIso8601String(),
        'requested_by_id' => $by,
        'file' => $name,
        'size_bytes' => 14,
        'sha256' => hash('sha256', 'export-content'),
        'expires_epoch' => now()->addDay()->getTimestamp(),
        'expires_at' => now()->addDay()->toIso8601String(),
    ], $overrides)));

    return $dir.'/'.$name;
}

it('writes the NAS request with exactly the expected fields and audits host and folder only', function () {
    $admin = confirmedAdmin();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/nas', nasForm(['host' => ' 192.168.1.20 ', 'accept_new_host_key' => true]))
        ->assertRedirect('/admin/backups')
        ->assertSessionHasNoErrors();

    $request = opsJson('nas-request.json');
    expect(array_keys($request))->toEqualCanonicalizing(['action', 'requested_at', 'requested_by_id', 'host', 'port', 'user', 'folder', 'password_encrypted', 'accept_new_host_key'])
        ->and($request['action'])->toBe('connect')
        ->and($request['host'])->toBe('192.168.1.20')
        ->and($request['port'])->toBe(22)
        ->and($request['password_encrypted'])->toBe($this->cipher)
        ->and($request['accept_new_host_key'])->toBeTrue()
        ->and($request['requested_by_id'])->toBe($admin->getKey());
    expect(glob($this->ops.'/.request-*'))->toBe([]);

    $log = AuditLog::query()->where('event', 'backup.nas.requested')->sole();
    expect(json_encode($log->toArray()))->toContain('192.168.1.20')->toContain('tms-backups')->not->toContain($this->cipher);
    expect(json_encode(session()->all()))->not->toContain($this->cipher);
});

it('asks to confirm the password before any request', function () {
    $admin = confirmedAdmin();

    $this->actingAs($admin)->post('/admin/backups/nas', nasForm())->assertRedirect(route('password.confirm'));
    $this->actingAs($admin)->post('/admin/backups/nas/disconnect')->assertRedirect(route('password.confirm'));
    $this->actingAs($admin)->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertRedirect(route('password.confirm'));
    expect(glob($this->ops.'/*-request.json'))->toBe([]);
});

it('is forbidden without settings.manage and absent in multi mode', function () {
    $this->actingAs(chargeRelations())->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/nas', nasForm())->assertForbidden();
    $this->actingAs(chargeRelations())->get('/admin/backups/export/download')->assertForbidden();

    config(['tms.mode' => 'multi']);
    $admin = confirmedAdmin();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post('/admin/backups/nas', nasForm())->assertNotFound();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertNotFound();
    $this->actingAs($admin)->get('/admin/backups/export/download')->assertNotFound();
    expect(glob($this->ops.'/*-request.json'))->toBe([]);
});

it('refuses when the server is not ready (no request key)', function () {
    unlink($this->ops.'/request-key.pem');
    $admin = confirmedAdmin();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/nas', nasForm())->assertSessionHasErrors(['request' => OpsRequests::ERROR_NOT_READY]);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertSessionHasErrors(['request' => OpsRequests::ERROR_NOT_READY]);
    expect(glob($this->ops.'/*-request.json'))->toBe([]);
    $this->actingAs($admin)->get('/admin/backups')->assertInertia(fn (Assert $p) => $p->where('request_key', null));
});

it('validates the NAS fields and the encrypted password', function (array $override, string $field) {
    $this->actingAs(confirmedAdmin())->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/nas', nasForm($override))->assertSessionHasErrors($field);
    expect($this->ops.'/nas-request.json')->not->toBeFile()
        ->and(json_encode(session()->all()))->not->toContain(nasForm($override)['password_encrypted']);
})->with([
    'user in the address' => [['host' => 'tms@nas.lan'], 'host'],
    'port too high' => [['port' => 70000], 'port'],
    'user with a space' => [['user' => 'tms backup'], 'user'],
    'folder with a slash' => [['folder' => 'a/b'], 'folder'],
    'plain password' => [['password_encrypted' => 'secret-en-clair'], 'password_encrypted'],
    'short cipher' => [['password_encrypted' => base64_encode(random_bytes(256))], 'password_encrypted'],
]);

it('refuses a second request while one is pending or running (409)', function () {
    $admin = confirmedAdmin();
    $session = ['auth.password_confirmed_at' => time()];

    $this->actingAs($admin)->withSession($session)->post('/admin/backups/nas', nasForm())->assertRedirect();
    $first = file_get_contents($this->ops.'/nas-request.json');
    $this->actingAs($admin)->withSession($session)->post('/admin/backups/nas', nasForm(['host' => 'other.lan']))->assertStatus(409);
    $this->actingAs($admin)->withSession($session)->post('/admin/backups/nas/disconnect')->assertStatus(409);
    expect(file_get_contents($this->ops.'/nas-request.json'))->toBe($first);

    unlink($this->ops.'/nas-request.json');
    file_put_contents($this->ops.'/nas-status.json', json_encode(['state' => 'running', 'action' => 'connect', 'started_at' => now()->subMinutes(2)->toIso8601String()]));
    $this->actingAs($admin)->withSession($session)->post('/admin/backups/nas', nasForm())->assertStatus(409);

    $other = confirmedAdmin();
    $this->actingAs($other)->withSession($session)->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertRedirect();
    $this->actingAs($other)->withSession($session)->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertStatus(409);
});

it('limits requests to 5 per hour per user, refused ones included', function () {
    $admin = confirmedAdmin();
    $session = ['auth.password_confirmed_at' => time()];

    foreach (range(1, 5) as $_) {
        @unlink($this->ops.'/nas-request.json');
        $this->actingAs($admin)->withSession($session)->post('/admin/backups/nas/disconnect')->assertRedirect();
    }
    @unlink($this->ops.'/nas-request.json');
    $this->actingAs($admin)->withSession($session)->post('/admin/backups/nas/disconnect')->assertStatus(429);
    expect($this->ops.'/nas-request.json')->not->toBeFile();
});

it('reads a running state older than 15 minutes as failed and accepts a new request', function () {
    file_put_contents($this->ops.'/nas-status.json', json_encode(['state' => 'running', 'action' => 'connect', 'started_at' => now()->subMinutes(16)->toIso8601String(), 'host' => 'nas.lan', 'folder' => 'tms-backups']));
    $admin = confirmedAdmin();

    expect(OpsRequests::nasStatus()['state'])->toBe('failed');
    $this->actingAs($admin)->get('/admin/backups')
        ->assertInertia(fn (Assert $p) => $p->where('nas.state', 'failed')->where('nas.message', fn ($m) => str_contains($m, "le serveur n'a pas répondu")));
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post('/admin/backups/nas', nasForm())->assertRedirect();
    expect($this->ops.'/nas-request.json')->toBeFile();
});

it('gives an export hours, not 15 minutes, before reading running as failed', function () {
    $admin = confirmedAdmin();
    $session = ['auth.password_confirmed_at' => time()];
    file_put_contents($this->ops.'/export-status.json', json_encode(['state' => 'running', 'requested_by_id' => 'x', 'started_at' => now()->subMinutes(40)->toIso8601String()]));

    expect(OpsRequests::exportStatus()['state'])->toBe('running');
    $this->actingAs($admin)->withSession($session)->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertStatus(409);

    file_put_contents($this->ops.'/export-status.json', json_encode(['state' => 'running', 'requested_by_id' => 'x', 'started_at' => now()->subHours(7)->toIso8601String()]));
    expect(OpsRequests::exportStatus()['state'])->toBe('failed');
});

it('checks the export by size on the page and by SHA-256 on download only', function () {
    $admin = confirmedAdmin();
    $file = readyExport($admin->getKey());
    file_put_contents($file, 'EXPORT-content');

    $this->actingAs($admin)->get('/admin/backups')->assertInertia(fn (Assert $p) => $p->where('export.state', 'done')->where('export.mine', true));
    $this->actingAs($admin)->get('/admin/backups/export/download')->assertStatus(410);

    file_put_contents($file, 'shorter');
    $this->actingAs($admin)->get('/admin/backups')->assertInertia(fn (Assert $p) => $p->where('export', null));
});

it('writes the disconnect request without any secret', function () {
    $admin = confirmedAdmin();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/nas/disconnect')->assertRedirect('/admin/backups');

    $request = opsJson('nas-request.json');
    expect(array_keys($request))->toEqualCanonicalizing(['action', 'requested_at', 'requested_by_id'])
        ->and($request['action'])->toBe('disconnect');
    expect(AuditLog::query()->where('event', 'backup.nas.disconnect_requested')->count())->toBe(1);
});

it('writes the export request with the cipher only', function () {
    $admin = confirmedAdmin();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/admin/backups/export', ['password_encrypted' => $this->cipher])->assertRedirect('/admin/backups');

    $request = opsJson('export-request.json');
    expect(array_keys($request))->toEqualCanonicalizing(['requested_at', 'requested_by_id', 'password_encrypted'])
        ->and($request['password_encrypted'])->toBe($this->cipher);
    $log = AuditLog::query()->where('event', 'backup.export.requested')->sole();
    expect(json_encode($log->toArray()))->not->toContain($this->cipher);
});

it('lets the requester download the export, and audits it', function () {
    $admin = confirmedAdmin();
    readyExport($admin->getKey());

    $this->actingAs($admin)->get('/admin/backups')
        ->assertInertia(fn (Assert $p) => $p->where('export.state', 'done')->where('export.mine', true)->where('export.size', '14 octets'));
    $response = $this->actingAs($admin)->get('/admin/backups/export/download')->assertOk();
    expect($response->streamedContent())->toBe('export-content')
        ->and($response->headers->get('content-disposition'))->toContain('tms-export-cap-20261206-1000-v0.15.57.tar');
    expect(AuditLog::query()->where('event', 'backup.export.downloaded')->count())->toBe(1);
});

it('refuses the download to another administrator (403) and names the requester', function () {
    $requester = confirmedAdmin();
    $requester->forceFill(['name' => 'Camille Martin'])->save();
    readyExport($requester->getKey());
    $other = confirmedAdmin();

    $this->actingAs($other)->get('/admin/backups/export/download')->assertForbidden();
    $this->actingAs($other)->get('/admin/backups')
        ->assertInertia(fn (Assert $p) => $p->where('export.mine', false)->where('export.requested_by', 'Camille Martin'));
});

it('answers 410 for an expired, missing or altered export', function () {
    $admin = confirmedAdmin();

    readyExport($admin->getKey(), ['expires_epoch' => now()->subMinute()->getTimestamp()]);
    $this->actingAs($admin)->get('/admin/backups/export/download')->assertStatus(410);

    $file = readyExport($admin->getKey());
    file_put_contents($file, 'replaced');
    $this->actingAs($admin)->get('/admin/backups/export/download')->assertStatus(410);

    $file = readyExport($admin->getKey());
    unlink($file);
    $this->actingAs($admin)->get('/admin/backups/export/download')->assertStatus(410);

    readyExport($admin->getKey(), ['file' => '../backup-status.json']);
    $this->actingAs($admin)->get('/admin/backups/export/download')->assertStatus(410);
});

it('shares the request key, the NAS state and a failed remote copy with the page', function () {
    file_put_contents($this->ops.'/backup-status.json', json_encode([
        'finished_at' => now()->subHours(2)->toIso8601String(), 'success' => true, 'size_bytes' => 10,
        'remote' => ['configured' => true, 'success' => false], 'snapshots' => [],
    ]));
    file_put_contents($this->ops.'/nas-status.json', json_encode([
        'state' => 'failed', 'action' => 'connect', 'started_at' => now()->subMinutes(5)->toIso8601String(),
        'finished_at' => now()->subMinutes(4)->toIso8601String(), 'message' => 'Le NAS nas.lan ne présente plus le même code de sécurité.',
        'host' => 'nas.lan', 'folder' => 'tms-backups', 'fingerprint' => 'SHA256:abc', 'fingerprint_changed' => true,
    ]));

    $this->actingAs(confirmedAdmin())->get('/admin/backups')
        ->assertInertia(fn (Assert $p) => $p
            ->where('request_key', fn ($k) => str_starts_with($k, '-----BEGIN PUBLIC KEY-----'))
            ->where('remote_failed', true)
            ->where('nas.state', 'failed')
            ->where('nas.fingerprint_changed', true)
            ->where('nas.host', 'nas.lan')
            ->where('nas.pending', false)
            ->where('export', null));

    // The menu badge is unchanged: a failed connection attempt does not light it.
    expect(BackupStatus::alert())->toBeNull();
});

it('confirms the password once, then comes back to the page with the forms', function () {
    $admin = confirmedAdmin();

    $this->actingAs($admin)->get('/admin/backups')->assertInertia(fn (Assert $p) => $p->where('password_confirmed', false));
    $this->actingAs($admin)->get('/admin/backups/confirm')->assertRedirect(route('password.confirm'));
    expect(session('url.intended'))->toEndWith('/admin/backups/confirm');

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/backups/confirm')->assertRedirect('/admin/backups');
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/backups')
        ->assertInertia(fn (Assert $p) => $p->where('password_confirmed', true));
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 1])->get('/admin/backups')
        ->assertInertia(fn (Assert $p) => $p->where('password_confirmed', false));
});
