{{--
    Convocations of an information meeting (InfoMeetingInvitationController
    → Gotenberg): one page per registered candidate, with the personal QR
    code of « Faire remplir sa fiche ». Every value is escaped with {{ }};
    the QR code is an SVG made by the server (InfoMeetingQr) from the URL.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Convocations - {{ $meeting['title'] }}</title>
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 11pt; line-height: 1.45; color: #1f2933; margin: 0; }
        section { page-break-after: always; }
        section:last-child { page-break-after: auto; }
        header img { max-height: 46pt; max-width: 160pt; display: block; margin-bottom: 4pt; }
        .issuer { font-size: 12pt; font-weight: 700; }
        h1 { font-size: 18pt; margin: 22pt 0 4pt; }
        .meeting { margin: 10pt 0 18pt; }
        .qr { width: 62mm; height: 62mm; margin: 12pt auto; }
        .qr svg { width: 100%; height: 100%; }
        .center { text-align: center; }
        .muted { color: #52606d; font-size: 9.5pt; word-break: break-all; }
    </style>
</head>
<body>
@foreach ($pages as $page)
<section>
    <header>
        @if ($company['logo'])
            <img src="{{ $company['logo'] }}" alt="">
        @endif
        <div class="issuer">{{ $company['name'] }}</div>
    </header>
    <h1>Convocation à l'info collective</h1>
    <p><strong>{{ $page['name'] }}</strong></p>
    <div class="meeting">
        <div>{{ $meeting['title'] }}</div>
        <div>Le {{ $meeting['day'] }}, de {{ $meeting['starts'] }} à {{ $meeting['ends'] }}</div>
        @if ($meeting['location'])
            <div>{{ $meeting['location'] }}</div>
        @endif
    </div>
    <p>Avant ou pendant l'info collective, scannez ce QR code avec votre téléphone pour remplir votre fiche :</p>
    <div class="qr">{!! $page['svg'] !!}</div>
    <p class="center muted">{{ $page['url'] }}<br>Lien personnel, valable jusqu'au {{ $page['expires_on'] }}.</p>
</section>
@endforeach
</body>
</html>
