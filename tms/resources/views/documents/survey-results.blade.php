{{--
    Results of a satisfaction questionnaire, without a name, for the archive
    of the session (Questionnaires\Results\SessionSurveysPieces → Gotenberg).
    Every value is escaped with {{ }}: never {!! !!} here. Self-contained.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Résultats du questionnaire</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; margin: 0; }
        h1 { font-size: 17pt; margin: 0 0 4pt; }
        .muted { color: #52606d; }
        .question { border-top: 0.75pt solid #cbd2d9; padding: 6pt 0; page-break-inside: avoid; }
        .label { font-weight: 700; }
        ul { margin: 3pt 0 0 14pt; padding: 0; }
        li { margin: 1pt 0; white-space: pre-wrap; }
    </style>
</head>
<body>
    <h1>Questionnaire de satisfaction</h1>
    <div>{{ $title }}</div>
    <div>{{ $session }}</div>
    <div class="muted">Envoyé le {{ $opened_on }}, résultats au {{ $date }}. Réponses sans nom.</div>
    <p>
        <strong>Réponses :</strong> {{ $results['answered'] }} sur {{ $results['invited'] }}@if ($results['response_rate'] !== null) ({{ $results['response_rate'] }} %)@endif<br>
        @if ($results['average'] !== null)<strong>Note moyenne :</strong> {{ $results['average_label'] }}<br>@endif
        @if ($results['satisfaction_rate'] !== null)<strong>Taux de satisfaction :</strong> {{ $results['satisfaction_rate'] }} %@endif
    </p>
    @foreach ($results['questions'] as $q)
        <div class="question">
            <div class="label">{{ $q['label'] }}</div>
            <div class="muted">{{ $q['answers'] }} réponse(s)</div>
            @if ($q['type'] === 'rating')
                <div>Moyenne : {{ $q['average_label'] }}</div>
                <div class="muted">@foreach ($q['distribution'] as $i => $n)Note {{ $i + 1 }} : {{ $n }}@unless ($loop->last) - @endunless @endforeach</div>
            @elseif ($q['type'] === 'choice')
                <ul>@foreach ($q['counts'] as $option => $n)<li>{{ $option }} : {{ $n }}</li>@endforeach</ul>
            @else
                <ul>@foreach ($q['texts'] as $t)<li>{{ $t }}</li>@endforeach</ul>
            @endif
        </div>
    @endforeach
</body>
</html>
