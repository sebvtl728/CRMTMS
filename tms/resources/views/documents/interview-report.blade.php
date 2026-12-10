{{--
    Interview report of a candidature (InterviewReportPdf::html → Gotenberg).
    Every value is escaped with {{ }}: never {!! !!} here (typed by users).
    Self-contained: inline styles, logo as a data URI; same layout as the
    online test copy (documents/online-test.blade.php).
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Compte rendu d'entretien - {{ $number }}</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 10pt; line-height: 1.4; color: #1f2933; margin: 0; }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24pt; }
        header img { max-height: 46pt; max-width: 160pt; display: block; margin-bottom: 4pt; }
        .issuer { font-size: 12pt; font-weight: 700; }
        h1 { margin: 0; font-size: 16pt; text-align: right; }
        .muted { color: #52606d; }
        table.info { border-collapse: collapse; margin: 12pt 0; width: 100%; }
        table.info th { text-align: left; width: 26%; padding: 2pt 6pt 2pt 0; vertical-align: top; }
        h2 { font-size: 12pt; margin: 14pt 0 6pt; border-bottom: 0.75pt solid #9aa5b1; padding-bottom: 2pt; }
        .text { white-space: pre-wrap; }
        .confidential { font-size: 9pt; margin-top: 18pt; }
    </style>
</head>
<body>
<header>
    <div>
        @if ($company['logo'])
            <img src="{{ $company['logo'] }}" alt="">
        @endif
        <div class="issuer">{{ $company['name'] }}</div>
    </div>
    <h1>Compte rendu d'entretien</h1>
</header>

<table class="info">
    <tr><th>Candidat</th><td>{{ $candidate }} <span class="muted">({{ $number }})</span></td></tr>
    <tr><th>Formation visée</th><td>{{ $training ?? 'Non choisie' }}</td></tr>
    @if ($positioning)
        <tr><th>Test de positionnement</th><td>{{ $positioning }}</td></tr>
    @endif
    <tr><th>Entretien le</th><td>{{ $at ?? 'Date non indiquée' }}</td></tr>
    <tr><th>Mené par</th><td>{{ $interviewer ?? 'Non indiqué' }}</td></tr>
</table>

<h2>Compte rendu</h2>
<div class="text">{{ filled($report) ? $report : 'Aucun compte rendu saisi.' }}</div>

<h2>Handicap et adaptations</h2>
<table class="info">
    <tr><th>RQTH</th><td>{{ $rqth ? 'Oui' : 'Non' }}</td></tr>
    <tr><th>Besoins d'adaptation</th><td class="text">{{ filled($adaptation) ? $adaptation : 'Aucun' }}</td></tr>
</table>

<p class="confidential muted">Document confidentiel : données sensibles du candidat. Édité le {{ $printed }}.</p>
</body>
</html>
