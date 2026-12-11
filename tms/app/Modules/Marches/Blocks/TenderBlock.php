<?php

namespace App\Modules\Marches\Blocks;

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Money;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderDocument;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Marches\Tenders\TenderMember;
use App\Modules\Marches\Tenders\TenderWriter;
use Carbon\CarbonImmutable;

/**
 * « Appel d'offres » on the page of an opportunity (spec M3 § 7): its
 * consultation, deadline (Paris), lots and results, groupement, documents and
 * « Créer l'engagement » once won; on an open opportunity of a funder, the
 * offer to turn it into an appel d'offres. Queries in fixed number.
 */
final class TenderBlock
{
    /** @return array{title: string, component: string, props: array<string, mixed>}|null */
    public static function for(string $opportunityId, User $viewer): ?array
    {
        $opportunities = app(Opportunities::class);
        $tender = Tender::query()->with(['lots', 'members', 'documents'])->where('opportunity_id', $opportunityId)->first();
        if ($tender === null) {
            return self::convert($opportunityId, $viewer);
        }
        $opportunity = $opportunities->find($opportunityId, $viewer);
        if ($opportunity === null) {
            return null;
        }
        $canEdit = $opportunities->find($opportunityId, $viewer, write: true) !== null;
        $items = ReferenceItem::withTrashed()
            ->whereIn('list', [ReferenceList::TenderRole, ReferenceList::TenderLotResult, ReferenceList::TenderDocumentType])
            ->get(['id', 'label', 'position']);
        $labels = $items->pluck('label', 'id')->all();
        $positions = $items->pluck('position', 'id')->all();
        $names = app(Fiches::class)->organisationLabels($tender->members->pluck('organisation_id')->all());
        $commitment = $tender->commitment_id === null ? null : PublicCommitment::query()->find($tender->commitment_id);
        $deadline = $tender->deadline_at === null ? null : CarbonImmutable::instance($tender->deadline_at)->setTimezone('Europe/Paris');
        $base = "/marches/tenders/{$tender->id}";

        return [
            'title' => 'Appel d\'offres',
            'component' => 'marches.tender',
            'props' => [
                'tender' => [
                    'id' => $tender->id,
                    'consultation_ref' => $tender->consultation_ref,
                    'subject' => $tender->subject,
                    'platform_url' => $tender->platform_url,
                    'deadline_input' => $deadline?->format('Y-m-d\TH:i'),
                    'deadline_label' => $deadline === null ? null : $deadline->format('d/m/Y').' à '.$deadline->format('H:i'),
                    'answer_expected_on' => $tender->answer_expected_on?->toDateString(),
                    'own_role_id' => $tender->own_role_id,
                    'own_role' => $tender->own_role_id === null ? null : ($labels[$tender->own_role_id] ?? null),
                ],
                'lots' => $tender->lots->sortBy([['number', 'asc'], ['id', 'asc']])->values()->map(fn (TenderLot $l) => [
                    'id' => $l->id,
                    'number' => $l->number,
                    'title' => $l->title,
                    'amount' => $l->amount === null ? null : str_replace('.', ',', (string) $l->amount),
                    'amount_label' => $l->amount === null ? null : Money::display(Money::cents((string) $l->amount)),
                    'result_id' => $l->result_id,
                    'result' => $labels[$l->result_id] ?? null,
                ])->all(),
                'members' => $tender->members->sortBy([['created_at', 'asc'], ['id', 'asc']])->values()->map(fn (TenderMember $m) => [
                    'id' => $m->id,
                    'organisation_id' => $m->organisation_id,
                    'label' => $names[$m->organisation_id]['label'] ?? '-',
                    'role_id' => $m->role_id,
                    'role' => $labels[$m->role_id] ?? null,
                    'share' => $m->share,
                ])->all(),
                'documents' => $tender->documents->sortBy(fn (TenderDocument $d) => $positions[$d->type_id] ?? PHP_INT_MAX)->values()->map(fn (TenderDocument $d) => [
                    'id' => $d->id,
                    'label' => $labels[$d->type_id] ?? '-',
                    'provided' => $d->provided,
                    'comment' => $d->comment,
                    'original_name' => $d->original_name,
                    'download_url' => $d->path === null ? null : "{$base}/documents/{$d->id}/file",
                ])->all(),
                'can_edit' => $canEdit,
                'commitment' => $commitment === null ? null : [
                    'title' => $commitment->title,
                    'url' => MarchesVisibility::allows($viewer, Permissions::VIEW, $commitment) ? "/marches/{$commitment->id}" : null,
                ],
                'create_commitment_url' => $opportunity['outcome'] === 'won' && $tender->commitment_id === null && $viewer->can(Permissions::MANAGE)
                    ? "/marches/create?tender={$tender->id}" : null,
                'base_url' => $base,
                'options' => [
                    'roles' => self::options(ReferenceList::TenderRole),
                    'results' => self::options(ReferenceList::TenderLotResult),
                ],
                'mimes' => TenderWriter::MIMES,
            ],
        ];
    }

    /**
     * On an open standard opportunity of a funder the viewer may write: « Transformer en appel d'offres ».
     *
     * @return array{title: string, component: string, props: array{convert_url: string}}|null
     */
    private static function convert(string $opportunityId, User $viewer): ?array
    {
        $opportunity = app(Opportunities::class)->find($opportunityId, $viewer, write: true);
        if ($opportunity === null || $opportunity['kind'] !== 'standard' || ! $opportunity['open'] || $opportunity['organisation_id'] === null
            || app(Funders::class)->find($opportunity['organisation_id']) === null) {
            return null;
        }

        return [
            'title' => 'Appel d\'offres',
            'component' => 'marches.tender-convert',
            'props' => ['convert_url' => "/marches/opportunities/{$opportunityId}/tender"],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private static function options(ReferenceList $list): array
    {
        return ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();
    }
}
