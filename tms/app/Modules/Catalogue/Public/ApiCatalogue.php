<?php

namespace App\Modules\Catalogue\Public;

use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiError;
use App\Modules\Api\Public\ApiResult;
use App\Modules\Catalogue\Training;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Core\References\ReferenceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The catalogue as the external API serves it (function catalogue.read):
 * active trainings only, their public fields, prices in cents. Never the
 * custom fields, the competences grid nor any internal note.
 */
final class ApiCatalogue
{
    public const PER_PAGE = 50;

    public static function handle(Request $request, ApiCaller $caller): ApiResult
    {
        $id = $request->route('id');
        if (is_string($id)) {
            $detail = self::show($id) ?? throw ApiError::of(404, 'introuvable', 'Formation introuvable.');

            return ApiResult::ok($detail, 1);
        }
        $data = $request->validate(['das' => ['nullable', 'uuid'], 'page' => ['nullable', 'integer', 'min:1']]);
        $list = self::list($data['das'] ?? null, (int) ($data['page'] ?? 1));

        return ApiResult::ok($list, count($list['formations']));
    }

    /** @return array{formations: list<array<string, mixed>>, page: int, pages: int, total: int} */
    public static function list(?string $dasId, int $page): array
    {
        $query = Training::query()->where('is_active', true)->when($dasId !== null, fn ($q) => $q->where('das_id', $dasId));
        $total = (clone $query)->count();
        $trainings = $query->orderBy('title')->orderBy('id')->forPage(max(1, $page), self::PER_PAGE)->get();
        $das = self::das($trainings);

        return [
            'formations' => $trainings->map(fn (Training $t): array => self::summary($t, $das))->values()->all(),
            'page' => max(1, $page),
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'total' => $total,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function show(string $id): ?array
    {
        $training = Training::query()->where('is_active', true)->find($id);
        if (! $training instanceof Training) {
            return null;
        }

        return [
            ...self::summary($training, self::das(collect([$training]))),
            'description' => $training->description,
            'objectifs' => $training->objectives ?? [],
            'methodes' => $training->methods,
            'evaluation' => $training->evaluation,
            'sanction' => $training->sanction,
            'accessibilite' => $training->accessibility,
            'modalites_acces' => $training->access_terms,
            'resultats' => $training->results,
        ];
    }

    /**
     * @param  array<string, string>  $das  id => label
     * @return array<string, mixed>
     */
    private static function summary(Training $t, array $das): array
    {
        return [
            'id' => $t->id,
            'code' => $t->code,
            'intitule' => $t->title,
            'das' => ['id' => $t->das_id, 'libelle' => $das[$t->das_id] ?? null],
            'duree_heures' => self::number($t->duration_hours),
            'duree_jours' => self::number($t->duration_days),
            'public' => $t->audience,
            'prerequis' => $t->prerequisites,
            'prix_entreprise_centimes' => TrainingData::cents($t->price_company),
            'prix_particulier_centimes' => TrainingData::cents($t->price_individual),
            'code_rncp' => $t->rncp_code,
            'code_rs' => $t->rs_code,
            'modifiee_le' => $t->updated_at?->timezone('Europe/Paris')->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Training>  $trainings
     * @return array<string, string>
     */
    private static function das(Collection $trainings): array
    {
        return ReferenceItem::query()->withTrashed()->whereKey($trainings->pluck('das_id')->unique()->values()->all())
            ->pluck('label', 'id')->all();
    }

    /** « 35.00 » → 35, « 3.50 » → 3.5 (a duration, never an amount). */
    private static function number(?string $value): int|float|null
    {
        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return fmod((float) $value, 1.0) === 0.0 ? (int) $value : round((float) $value, 2);
    }
}
