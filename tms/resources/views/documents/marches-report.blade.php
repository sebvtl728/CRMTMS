{{--
    « Bilan de l'engagement » (Marchés M6a, CommitmentReportController::pdf).
    Escaped values only; no external resource.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'">
    <title>Bilan de l'engagement {{ $header['reference'] }}</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; }
        h1 { font-size: 16pt; margin: 0 0 4pt; }
        h2 { font-size: 11.5pt; margin: 14pt 0 4pt; border-bottom: 0.75pt solid #d9e2ec; padding-bottom: 2pt; }
        h3 { font-size: 9.5pt; margin: 8pt 0 2pt; color: #52606d; }
        .muted { color: #52606d; }
        .lot { page-break-inside: avoid; }
        table { border-collapse: collapse; width: 100%; margin-top: 2pt; }
        th, td { padding: 2pt 4pt; border-bottom: 0.5pt solid #e4e7eb; text-align: left; font-size: 8.5pt; }
        th { color: #52606d; font-weight: 600; }
        td.r, th.r { text-align: right; }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: 1pt 10pt; margin: 6pt 0 0; }
        dt { color: #52606d; }
        dd { margin: 0; }
    </style>
</head>
<body>
    <h1>Bilan de l'engagement {{ $header['reference'] }}</h1>
    <div class="muted">{{ $header['title'] }} · arrêté au {{ $date($header['as_of']) }}</div>
    <dl>
        <dt>Acheteur</dt><dd>{{ $header['buyer'] ?? '—' }}</dd>
        <dt>Type</dt><dd>{{ $header['type'] ?? '—' }}</dd>
        <dt>Période</dt><dd>du {{ $date($header['starts_on']) }} au {{ $date($header['ends_on']) }}</dd>
        @if ($header['billing_mode'])<dt>Mode de facturation</dt><dd>{{ $header['billing_mode'] }}</dd>@endif
        @if ($header['responsible'])<dt>Responsable</dt><dd>{{ $header['responsible'] }}</dd>@endif
    </dl>

    @foreach ([...$lots, ['number' => null, 'title' => 'Total de l\'engagement', 'training_titles' => [], 'prescribers' => [], ...$total]] as $lot)
        <div class="lot">
            <h2>{{ $lot['number'] === null ? $lot['title'] : 'Lot '.$lot['number'].' : '.$lot['title'] }}</h2>
            @if ($lot['training_titles'])<div class="muted">{{ implode(', ', $lot['training_titles']) }}</div>@endif
            <table>
                <tr><th>Places achetées</th><th class="r">Entrées</th><th class="r">Abandons</th><th class="r">Liste d'attente</th><th class="r">Restantes</th><th class="r">Heures commandées</th><th class="r">Heures réalisées</th><th class="r">Montant consommé</th></tr>
                <tr>
                    <td>{{ $int($lot['places']['bought'] ?? null) }}</td><td class="r">{{ $int($lot['places']['entered'] ?? null) }}</td>
                    <td class="r">{{ $int($lot['places']['abandoned'] ?? null) }}</td><td class="r">{{ $int($lot['places']['waitlisted'] ?? null) }}</td>
                    <td class="r">{{ $int($lot['places']['remaining'] ?? null) }}</td><td class="r">{{ $hours($lot['ordered']['minutes']) }}</td>
                    <td class="r">{{ $hours($lot['consumed']['minutes']) }}</td><td class="r">{{ $amount($lot['consumed']['amount_cents']) }}</td>
                </tr>
            </table>
            @if ($lot['prescribers'])
                <h3>Prescripteurs</h3>
                <table>
                    <tr><th>Prescripteur</th><th class="r">Orientés</th><th class="r">Entrés</th><th class="r">Sortis</th></tr>
                    @foreach ($lot['prescribers'] as $p)
                        <tr><td>{{ $p['label'] }}</td><td class="r">{{ $int($p['oriented']) }}</td><td class="r">{{ $int($p['entered']) }}</td><td class="r">{{ $int($p['exited']) }}</td></tr>
                    @endforeach
                </table>
            @endif
            <h3>Sorties et résultats</h3>
            <table>
                <tr><th>Situation</th>@foreach ($families as $label)<th class="r">{{ $label }}</th>@endforeach</tr>
                <tr><td>À la sortie</td>@foreach ($families as $key => $label)<td class="r">{{ $int($lot['exits']['at_exit'][$key] ?? 0) }}</td>@endforeach</tr>
                <tr><td>À 6 mois</td>@foreach ($families as $key => $label)<td class="r">{{ $int($lot['exits']['at_six_months'][$key] ?? 0) }}</td>@endforeach</tr>
            </table>
        </div>
    @endforeach
</body>
</html>
