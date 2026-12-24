<?php

use App\Modules\Core\Users\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

// Accounts belong to an organisme: the test body acts for the default tenant.
beforeEach(fn () => inTenant());

it('renders the reset password link screen', function () {
    $this->get('/forgot-password')->assertStatus(200);
});

it('sends a reset password link', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

it('renders the reset password screen', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $this->get('/reset-password/'.$notification->token)->assertStatus(200);

        return true;
    });
});

it('resets the password with a valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'nouveau-mot-de-passe-solide',
            'password_confirmation' => 'nouveau-mot-de-passe-solide',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

it('revokes every session and the remember token after a password reset', function () {
    Notification::fake();
    $user = User::factory()->create(['remember_token' => 'ancien-jeton']);
    $session = Str::random(40);
    DB::table('sessions')->insert(['id' => $session, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'nouveau-mot-de-passe-solide',
            'password_confirmation' => 'nouveau-mot-de-passe-solide',
        ])->assertRedirect(route('login'));

        return true;
    });

    expect(DB::table('sessions')->where('id', $session)->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe('ancien-jeton');
});

it('limits reset link requests per address, whatever the e-mail', function () {
    Notification::fake();

    // The broker waits 60 s per e-mail only: without this limit, one address could
    // flood every account (and the mail server) by changing the e-mail each time.
    foreach (range(1, 6) as $i) {
        $this->post('/forgot-password', ['email' => "inconnu{$i}@exemple.fr"])->assertSessionHasNoErrors();
    }

    $this->post('/forgot-password', ['email' => 'inconnu7@exemple.fr'])->assertStatus(429);
});

it('limits reset attempts per address', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $i) {
        $this->post('/reset-password', [
            'token' => str_repeat('x', 64), 'email' => $user->email,
            'password' => 'nouveau-mot-de-passe-solide', 'password_confirmation' => 'nouveau-mot-de-passe-solide',
        ])->assertSessionHasErrors('email');
    }

    $this->post('/reset-password', [
        'token' => str_repeat('x', 64), 'email' => $user->email,
        'password' => 'nouveau-mot-de-passe-solide', 'password_confirmation' => 'nouveau-mot-de-passe-solide',
    ])->assertStatus(429);
});

it('uses a reset link only once', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->post('/forgot-password', ['email' => $user->email]);

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });
    $reset = fn (string $password) => $this->post('/reset-password', [
        'token' => $token, 'email' => $user->email, 'password' => $password, 'password_confirmation' => $password,
    ]);

    $reset('premier-mot-de-passe-solide')->assertSessionHasNoErrors()->assertRedirect(route('login'));
    $reset('second-mot-de-passe-solide')->assertSessionHasErrors('email');

    expect(Hash::check('premier-mot-de-passe-solide', $user->fresh()->password))->toBeTrue();
});

it('refuses a reset link older than 60 minutes', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->post('/forgot-password', ['email' => $user->email]);

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    expect(config('auth.passwords.users.expire'))->toBe(60);
    $this->travel(61)->minutes();

    $this->post('/reset-password', [
        'token' => $token, 'email' => $user->email,
        'password' => 'nouveau-mot-de-passe-solide', 'password_confirmation' => 'nouveau-mot-de-passe-solide',
    ])->assertSessionHasErrors('email');
    expect(Hash::check('nouveau-mot-de-passe-solide', $user->fresh()->password))->toBeFalse();
});
