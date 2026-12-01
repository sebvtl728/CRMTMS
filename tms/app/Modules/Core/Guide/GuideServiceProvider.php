<?php

namespace App\Modules\Core\Guide;

use Illuminate\Support\ServiceProvider;

/** The user guide: the registry is filled by each module in its boot(), so this provider comes first. */
class GuideServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GuideRenderer::class);
    }
}
