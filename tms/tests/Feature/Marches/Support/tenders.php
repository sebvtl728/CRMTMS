<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderLot;

require_once __DIR__.'/marches.php';

/*
 * Appels d'offres (M3) written through the HTTP routes, as the acting user.
 */

function tdResult(string $label): string
{
    return crmItem(ReferenceList::TenderLotResult, $label)->id;
}

/** @param array<string, mixed> $overrides */
function tdCreate(array $overrides = []): Tender
{
    test()->post('/marches/tenders', [
        'title' => 'Formations HACCP 2027',
        'buyer_organisation_id' => mkBuyer(),
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'consultation_ref' => '2027-RGE-04',
        'subject' => 'Formations hygiène des demandeurs d\'emploi',
        'platform_url' => 'https://marches.example.test/consultation/4',
        'deadline_at' => '2027-01-15T12:00',
        'answer_expected_on' => '2027-03-01',
        ...$overrides,
    ])->assertSessionHasNoErrors()->assertRedirect();

    return Tender::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
}

function tdLot(Tender $tender, string $number, string $amount, string $result = 'En attente'): TenderLot
{
    test()->post("/marches/tenders/{$tender->id}/lots", ['number' => $number, 'title' => 'Lot '.$number, 'amount' => $amount, 'result_id' => tdResult($result)])
        ->assertSessionHasNoErrors();

    return TenderLot::query()->where('tender_id', $tender->id)->where('number', $number)->firstOrFail();
}

function tdResultOf(Tender $tender, TenderLot $lot, string $result): void
{
    test()->put("/marches/tenders/{$tender->id}/lots/{$lot->id}", ['number' => $lot->number, 'title' => $lot->title, 'amount' => $lot->amount, 'result_id' => tdResult($result)])
        ->assertSessionHasNoErrors();
}

function tdOpportunity(Tender $tender): Opportunity
{
    return Opportunity::query()->with(['stage', 'lossReason'])->findOrFail($tender->opportunity_id);
}
