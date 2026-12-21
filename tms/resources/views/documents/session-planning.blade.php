{{--
    Planning of a session joined to a quote (QuotePlanning → Gotenberg). Every
    value is escaped with {{ }}: never {!! !!} here. Self-contained: inline
    styles, system fonts, logo as a data URI; the CSP below forbids any fetch.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Planning {{ $session['number'] }}</title>
    <style>
        @page { size: A4; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif;
            font-size: 9.5pt; line-height: 1.45; color: #1f2933;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24pt; border-bottom: 0.75pt solid #cbd2d9; padding-bottom: 8pt; }
        header img { max-height: 54pt; max-width: 170pt; display: block; margin-bottom: 4pt; }
        .company { font-weight: 700; font-size: 11pt; }
        .muted { color: #52606d; }
        .small { font-size: 8pt; }
        .edited { text-align: right; }
        h1 { font-size: 18pt; margin: 16pt 0 4pt; }
        h2 { font-size: 11pt; margin: 14pt 0 4pt; color: #102a43; border-bottom: 0.5pt solid #e4e7eb; padding-bottom: 2pt; }
        p { margin: 2pt 0; }
        table { width: 99.5%; border-collapse: collapse; margin-top: 6pt; }
        th, td { padding: 3pt 6pt; border: 0.5pt solid #e4e7eb; vertical-align: top; text-align: left; }
        th { color: #102a43; background: #f5f7fa; }
        tr { page-break-inside: avoid; }
        .nowrap { white-space: nowrap; }
    </style>
</head>
<body>
    <header>
        <div>
            @if ($company !== null)
                @if ($company['logo'])
                    <img src="{{ $company['logo'] }}" alt="">
                @endif
                <div class="company">{{ $company['name'] }}</div>
                @if ($company['address'] !== '')
                    <div class="muted small">{{ $company['address'] }}</div>
                @endif
                <div class="muted small">{{ $company['contact'] }}</div>
                @if ($company['nda'])
                    <div class="muted small">Déclaration d'activité n° {{ $company['nda'] }}</div>
                @endif
            @endif
        </div>
        <div class="edited muted small">Planning établi le {{ $edited }}</div>
    </header>

    <h1>Planning prévisionnel</h1>
    <p><strong>{{ $session['title'] }}</strong></p>
    <p>Session {{ $session['number'] }}, {{ $session['dates'] }}</p>
    @if ($session['place'])
        <p>Lieu : {{ $session['place'] }}</p>
    @endif

    @if ($seances !== [])
        @php($hasPlace = array_filter(array_column($seances, 'place')) !== [])
        <h2>Séances</h2>
        <table>
            <thead><tr><th>Date</th><th>Horaires</th><th>Module</th>@if ($hasPlace)<th>Lieu</th>@endif</tr></thead>
            <tbody>
                @foreach ($seances as $s)
                    <tr>
                        <td class="nowrap">{{ $s['day'] }}</td>
                        <td class="nowrap">{{ $s['hours'] }}</td>
                        <td>{{ $s['module'] ?? '-' }}</td>
                        @if ($hasPlace)
                            <td>{{ $s['place'] ?? '-' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($intervals !== [])
        <h2>Modules</h2>
        <table>
            <thead><tr><th>Module</th><th>Dates</th></tr></thead>
            <tbody>
                @foreach ($intervals as $m)
                    <tr><td>{{ $m['module'] ?? '-' }}</td><td class="nowrap">{{ $m['dates'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($placements !== [])
        <h2>Périodes en entreprise</h2>
        <table>
            <thead><tr><th>Période</th><th>Dates</th></tr></thead>
            <tbody>
                @foreach ($placements as $p)
                    <tr><td>{{ $p['label'] }}</td><td class="nowrap">{{ $p['dates'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="muted small" style="margin-top: 10pt">Ce planning est prévisionnel : les dates, les horaires et les lieux peuvent être ajustés.</p>
</body>
</html>
