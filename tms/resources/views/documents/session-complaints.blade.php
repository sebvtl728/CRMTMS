{{--
    Complaints about a session, for its archive (Qualite\Public\SessionComplaints
    → Gotenberg). Every value is escaped with {{ }}: never {!! !!} here.
    Self-contained: inline styles, no external resource.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Réclamations de la session</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9.5pt; line-height: 1.4; color: #1f2933; margin: 0; }
        h1 { font-size: 17pt; margin: 0 0 4pt; }
        h2 { font-size: 12.5pt; margin: 16pt 0 4pt; }
        .muted { color: #52606d; }
        .text { white-space: pre-wrap; margin: 2pt 0 6pt; }
        .label { font-weight: 700; font-size: 8.5pt; margin-top: 4pt; }
    </style>
</head>
<body>
    <h1>Réclamations de la session</h1>
    <div>{{ $session }}</div>
    <div class="muted">Édité le {{ $date }}</div>
    @foreach ($rows as $r)
        <h2>{{ $r['subject'] }}</h2>
        <div class="muted">Reçue le {{ $r['received_on'] }}@if ($r['channel']) ({{ $r['channel'] }})@endif, émise par {{ $r['complainant'] }} - {{ $r['status'] }}</div>
        @if ($r['description'])<div class="label">Description</div><div class="text">{{ $r['description'] }}</div>@endif
        <div class="label">Réponse @if ($r['responded_on'])du {{ $r['responded_on'] }}@endif</div>
        <div class="text">{{ $r['response'] ?? 'Pas encore de réponse.' }}</div>
    @endforeach
</body>
</html>
