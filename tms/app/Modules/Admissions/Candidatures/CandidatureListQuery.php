<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\Alternance\ContractType;
use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Positioning\PositioningSending;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Sessions\Public\Admission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * The single query of the candidature list and its export: the view scope,
 * the trash left out, a tab and the filters.
 *
 * Tabs (onglet): « candidats » (default: not admitted yet, or admitted
 * without a live dossier; rejected and withdrawn only when the stage filter
 * asks for them), « stagiaires » (a live dossier, no contract),
 * « alternants » (a live dossier and a contract), « tous ».
 */
final class CandidatureListQuery
{
    public const TABS = ['candidats', 'stagiaires', 'alternants', 'tous'];

    /** Pathway filter: a Pathway value, or « a_definir » (undecided). */
    public const UNDECIDED = 'a_definir';

    /**
     * Dossier filter « Admis, dossier à créer »: admitted, no live dossier,
     * and the user may create it (the update right on the candidature and
     * sessions.dossiers.update in its DAS, as DossierCreationController).
     */
    public const TO_CREATE = 'a_creer';

    /** Info meeting filter: registered to one, then present, absent or not marked. */
    public const INFO_MEETING = ['inscrit', 'present', 'absent', 'non_note'];

    /**
     * @param  array<string, mixed>  $input
     * @return array{onglet: string, etape: ?string, formation: ?string, das: ?string, responsable: ?string, contrat: ?string, parcours: ?string, test_par: ?string, dossier: ?string, info_coll: ?string, q: ?string}
     */
    public static function filters(array $input): array
    {
        $text = fn (string $key) => is_string($input[$key] ?? null) && trim($input[$key]) !== '' ? trim($input[$key]) : null;
        $uuid = fn (string $key) => ($v = $text($key)) !== null && Str::isUuid($v) ? $v : null;
        $tab = $text('onglet');
        $stage = $text('etape');
        $contract = $text('contrat');
        $pathway = $text('parcours');
        // « apprenants » was the tab of the trainees before 0.9.2.
        $tab = $tab === 'apprenants' ? 'stagiaires' : $tab;

        return [
            'onglet' => in_array($tab, self::TABS, true) ? $tab : 'candidats',
            'etape' => $stage !== null && CandidatureStatus::tryFrom($stage) !== null ? $stage : null,
            'formation' => $uuid('formation'),
            'das' => $uuid('das'),
            'responsable' => $uuid('responsable'),
            'contrat' => $contract !== null && ContractType::tryFrom($contract) !== null ? $contract : null,
            'parcours' => $pathway !== null && ($pathway === self::UNDECIDED || Pathway::tryFrom($pathway) !== null) ? $pathway : null,
            // The positioning test sent back by the candidate on a link this user generated (« À traiter »).
            'test_par' => $uuid('test_par'),
            'dossier' => $text('dossier') === self::TO_CREATE ? self::TO_CREATE : null,
            'info_coll' => in_array($text('info_coll'), self::INFO_MEETING, true) ? $text('info_coll') : null,
            'q' => $text('q'),
        ];
    }

    /**
     * @param  array{onglet: string, etape: ?string, formation: ?string, das: ?string, responsable: ?string, contrat: ?string, parcours: ?string, test_par: ?string, dossier: ?string, info_coll: ?string, q: ?string}  $filters
     * @return Builder<Candidature>
     */
    public static function build(User $user, array $filters): Builder
    {
        $query = AdmissionsVisibility::candidatures(Candidature::query(), $user);
        $live = Admission::liveDossierIds();
        $hasContract = fn (Builder $q) => $q->whereIn('candidatures.id', AlternanceContract::query()->select('candidature_id'));

        match ($filters['onglet']) {
            'candidats' => $query
                ->when($filters['etape'] === null, fn (Builder $q) => $q->whereNotIn('candidatures.status', [CandidatureStatus::Rejected->value, CandidatureStatus::Withdrawn->value]))
                ->where(fn (Builder $q) => $q->whereNull('candidatures.dossier_id')->orWhereNotIn('candidatures.dossier_id', $live)),
            'stagiaires' => $query->whereIn('candidatures.dossier_id', $live)
                ->whereNotIn('candidatures.id', AlternanceContract::query()->select('candidature_id')),
            'alternants' => $hasContract($query->whereIn('candidatures.dossier_id', $live)),
            default => $query,
        };

        $query->when($filters['etape'], fn (Builder $q, string $v) => $q->where('candidatures.status', $v))
            ->when($filters['formation'], fn (Builder $q, string $v) => $q->where('candidatures.training_id', $v))
            ->when($filters['das'], fn (Builder $q, string $v) => $q->where('candidatures.das_id', $v))
            ->when($filters['responsable'], fn (Builder $q, string $v) => $q->where('candidatures.responsible_user_id', $v))
            ->when($filters['contrat'], fn (Builder $q, string $v) => $q->whereIn('candidatures.id', AlternanceContract::query()->where('contract_type', $v)->select('candidature_id')))
            ->when($filters['parcours'], fn (Builder $q, string $v) => $v === self::UNDECIDED
                ? $q->whereNull('candidatures.pathway')
                : $q->where('candidatures.pathway', $v))
            ->when($filters['test_par'] ?? null, fn (Builder $q, string $v) => $q->whereIn('candidatures.id', PositioningSending::query()
                ->whereNotNull('submitted_at')->where('created_by', $v)->select('candidature_id')))
            ->when($filters['info_coll'] ?? null, fn (Builder $q, string $v) => match ($v) {
                'present', 'absent' => $q->where('candidatures.info_meeting_attendance', $v),
                'non_note' => $q->whereNotNull('candidatures.info_meeting_id')->whereNull('candidatures.info_meeting_attendance'),
                default => $q->whereNotNull('candidatures.info_meeting_id'),
            })
            ->when(($filters['dossier'] ?? null) === self::TO_CREATE, fn (Builder $q) => self::toCreate($q, $user, $live))
            ->when($filters['q'], function (Builder $q, string $v): void {
                $people = app(Trainees::class)->matchingIds($v);
                $q->where(fn (Builder $w) => $w->where('candidatures.number', 'ilike', '%'.addcslashes($v, '\\%_').'%')->orWhereIn('candidatures.person_id', $people));
            });

        return $query->orderByDesc('candidatures.created_at')->orderByDesc('candidatures.id');
    }

    /**
     * @param  Builder<Candidature>  $query
     * @return Builder<Candidature>
     */
    private static function toCreate(Builder $query, User $user, QueryBuilder $live): Builder
    {
        $das = Admission::dossierCreationDasIds($user);

        return AdmissionsVisibility::candidatures($query, $user, Permissions::CANDIDATURES_UPDATE)
            ->where('candidatures.status', CandidatureStatus::Admitted->value)
            ->where(fn (Builder $q) => $q->whereNull('candidatures.dossier_id')->orWhereNotIn('candidatures.dossier_id', $live))
            ->when($das !== null, fn (Builder $q) => $q->whereIn('candidatures.das_id', $das));
    }

    /**
     * Number of candidatures of each tab under the same filters.
     *
     * @param  array{onglet: string, etape: ?string, formation: ?string, das: ?string, responsable: ?string, contrat: ?string, parcours: ?string, test_par: ?string, dossier: ?string, info_coll: ?string, q: ?string}  $filters
     * @return array<string, int>
     */
    public static function counts(User $user, array $filters): array
    {
        $counts = [];
        foreach (self::TABS as $tab) {
            $counts[$tab] = self::build($user, ['onglet' => $tab] + $filters)->reorder()->count();
        }

        return $counts;
    }
}
