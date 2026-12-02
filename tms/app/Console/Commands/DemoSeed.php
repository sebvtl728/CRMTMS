<?php

namespace App\Console\Commands;

use App\Modules\Core\Platform\Demo\DemoContext;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\Platform\Sandbox;
use App\Modules\Core\Security\DatabaseErrorLog;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Fills the local sandbox with a demo data set (accounts, CRM, catalogue…),
 * written by each module's contributor (DemoData). Never on a server:
 * refused unless Sandbox::enabled(). Idempotent: nothing is done when the
 * demo commercial account already exists. All or nothing (one transaction).
 *
 * Passwords: TMS_DEMO_PASSWORD, or a random one printed once; the accounts
 * whose role requires 2FA get TMS_DEMO_TOTP_SECRET when it is set.
 */
class DemoSeed extends Command
{
    protected $signature = 'tms:demo:seed {--tenant= : identifiant (slug) de l\'organisme ; défaut : l\'unique organisme}';

    protected $description = 'Remplit le bac à sable local avec un jeu de démonstration (jamais sur un serveur)';

    public function handle(): int
    {
        if (! Sandbox::enabled()) {
            $this->error('Refusé : cette instance n\'est pas un bac à sable.');

            return self::FAILURE;
        }

        $slug = $this->option('tenant');
        $tenants = Tenant::query()->where('status', TenantStatus::Active)
            ->when(is_string($slug) && $slug !== '', fn ($q) => $q->where('slug', $slug))->get();
        if ($tenants->count() !== 1) {
            $this->error($tenants->isEmpty() ? 'Organisme introuvable.' : 'Plusieurs organismes : précisez --tenant=<identifiant>.');

            return self::FAILURE;
        }
        $target = $tenants->sole();

        $password = config('tms.demo_password');
        $generated = ! is_string($password) || $password === '';
        $secret = config('tms.demo_totp_secret');
        $context = new DemoContext($generated ? Str::password(16) : $password, is_string($secret) && $secret !== '' ? $secret : null);

        // One organisme, in its context (restored afterwards); a failure rolls everything back and is reported.
        try {
            $seeded = app(TenantContext::class)->run($target, function () use ($context): bool {
                if (DemoContext::present()) {
                    return false;
                }
                DB::transaction(fn () => DemoData::run($context));

                return true;
            });
        } catch (Throwable $e) {
            Log::error('Jeu de démonstration non créé', ['tenant_id' => $target->id, ...DatabaseErrorLog::context($e)]);
            $this->error('Jeu de démonstration non créé : '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $seeded) {
            $this->info('Jeu de démonstration déjà présent.');

            return self::SUCCESS;
        }

        foreach ($context->notes() as $note) {
            $this->warn($note);
        }
        if ($context->totpSecret === null) {
            $this->warn('Comptes admin et direction sans 2FA : définissez TMS_DEMO_TOTP_SECRET.');
        }
        $this->info("Jeu de démonstration créé pour « {$target->name} » : comptes <clé>@".DemoContext::DOMAIN.' ('.implode(', ', DemoContext::USERS).').');
        if ($generated) {
            $this->line('Mot de passe des comptes de démonstration (affiché une seule fois) : '.OutputFormatter::escape($context->password));
        }

        return self::SUCCESS;
    }
}
