<?php

namespace App\Modules\Core\Guide;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** The user guide: the registry is filled by each module in its boot(), so this provider comes first. */
class GuideServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GuideRenderer::class);
        GuideMailTemplate::register();
    }

    public function boot(): void
    {
        RateLimiter::for('guide-send', fn (Request $request) => Limit::perMinute(20)->by('guide-send:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
