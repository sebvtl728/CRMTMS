<?php

namespace App\Modules\Api\Figures;

use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiError;
use App\Modules\Api\Public\ApiFigures;
use App\Modules\Api\Public\ApiResult;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * GET /api/v1/chiffres?du=&au=&das=: the declared indicators over a period
 * of Paris days (default: the current month; 366 days at most), cached
 * 5 minutes per organisme and filters.
 */
final class FiguresHandler
{
    public const MAX_DAYS = 366;

    public const CACHE_SECONDS = 300;

    public static function handle(Request $request, ApiCaller $caller): ApiResult
    {
        $data = $request->validate([
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:du'],
            'das' => ['nullable', 'uuid'],
        ], [], ['du' => 'du', 'au' => 'au']);
        $month = CarbonImmutable::now('Europe/Paris');
        $from = CarbonImmutable::parse($data['du'] ?? $month->startOfMonth()->toDateString(), 'Europe/Paris')->startOfDay();
        $to = CarbonImmutable::parse($data['au'] ?? ($data['du'] ?? null ? $from->endOfMonth()->toDateString() : $month->endOfMonth()->toDateString()), 'Europe/Paris')->startOfDay();
        if ($to->lt($from)) {
            throw ApiError::of(422, 'donnees_invalides', 'Les données envoyées sont invalides.', ['au' => 'La fin de la période doit suivre son début.']);
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw ApiError::of(422, 'donnees_invalides', 'Les données envoyées sont invalides.', ['au' => 'La période est de '.self::MAX_DAYS.' jours au plus.']);
        }
        $das = $data['das'] ?? null;
        $key = 'tenant:'.app(TenantContext::class)->id().':api:figures:'.sha1($from->toDateString().'|'.$to->toDateString().'|'.$das);
        $body = Cache::remember($key, self::CACHE_SECONDS, fn (): array => self::compute($from, $to, $das));

        return ApiResult::ok($body, count($body['indicateurs']));
    }

    /** @return array{periode: array{du: string, au: string}, indicateurs: list<array<string, mixed>>} */
    private static function compute(CarbonImmutable $from, CarbonImmutable $to, ?string $das): array
    {
        $out = [];
        foreach (ApiFigures::all() as $key => $figure) {
            $value = ($figure['compute'])($from, $to, $das);
            $out[] = ['cle' => $key, 'libelle' => $figure['label'], 'valeur' => $value['valeur'] ?? null, 'unite' => $figure['unit'],
                ...(isset($value['detail']) ? ['detail' => $value['detail']] : [])];
        }

        return ['periode' => ['du' => $from->toDateString(), 'au' => $to->toDateString()], 'indicateurs' => $out];
    }
}
