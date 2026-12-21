<?php

namespace App\Modules\Telephonie;

use App\Modules\Core\Audit\MorphAliases;
use App\Modules\Telephonie\Extensions\PhoneExtension;
use Illuminate\Support\ServiceProvider;

class TelephonieServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        MorphAliases::register([PhoneExtension::MORPH_ALIAS => PhoneExtension::class]);
    }
}
