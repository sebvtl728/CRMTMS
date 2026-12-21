{{--
    « Carte d'étudiant des métiers » (Admissions\Alternance\StudentCard →
    Gotenberg): the mentions of article D6222-44, front and back side by side
    at the size of a bank card, to cut out and fold. Every value is escaped
    with {{ }}: never {!! !!} here. Self-contained.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:">
    <title>Carte d'étudiant des métiers {{ $number }}</title>
    <style>
        @page { size: A4; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "Liberation Sans", "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 7pt; line-height: 1.3; color: #1d1d1f; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .help { font-size: 9pt; color: #52606d; margin: 0 0 6mm; }
        .sheet { display: flex; }
        .face { position: relative; width: 85.6mm; height: 54mm; padding: 3mm; border: 0.3pt dashed #9aa5b1; overflow: hidden; }
        .face + .face { border-left: 0; }
        .title { font-size: 9.5pt; font-weight: bold; color: #0066cc; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; height: 11mm; }
        .ministry { width: 20mm; height: 10mm; }
        .main { display: flex; gap: 3mm; }
        .photo { flex: none; width: 23mm; height: 30mm; }
        .fields { flex: 1; min-width: 0; }
        .k { color: #52606d; font-size: 6pt; }
        .v { font-size: 8pt; font-weight: bold; overflow-wrap: anywhere; }
        .sign { width: 34mm; height: 9mm; }
        .stamp { width: 40mm; height: 14mm; }
        img { display: block; width: 100%; height: 100%; object-fit: contain; object-position: left center; }
        .photo img { object-fit: cover; object-position: center; }
        .ministry img { object-position: right top; }
        .empty { border: 0.4pt solid #9aa5b1; color: #52606d; font-size: 6pt; padding: 0.6mm; }
        .foot { position: absolute; left: 3mm; right: 3mm; bottom: 2mm; font-size: 6.5pt; }
    </style>
</head>
<body>
    <p class="help">Imprimer à 100 %, découper sur les pointillés, puis plier entre le recto et le verso.</p>
    <div class="sheet">
        <div class="face">
            <div class="top">
                <div class="title">Carte d'étudiant des métiers</div>
                <div class="ministry @if ($card['ministry'] === null) empty @endif">@if ($card['ministry'] !== null)<img src="{{ $card['ministry'] }}" alt="Ministère">@else Logo du ministère @endif</div>
            </div>
            <div class="main">
                <div class="photo @if ($card['photo'] === null) empty @endif">@if ($card['photo'] !== null)<img src="{{ $card['photo'] }}" alt="Photo">@else Photo @endif</div>
                <div class="fields">
                    <div class="v">{{ $card['last_name'] }} {{ $card['first_name'] }}</div>
                    <div><span class="k">Date de naissance :</span> {{ $card['birth_date'] ?? '' }}</div>
                    <div><span class="k">Formation :</span> du {{ $card['training'] }}</div>
                    @if ($card['contract'] !== null)
                        <div><span class="k">Contrat :</span> du {{ $card['contract'] }}</div>
                    @endif
                    <div class="k">Signature du titulaire</div>
                    <div class="sign @if ($card['signature'] === null) empty @endif">@if ($card['signature'] !== null)<img src="{{ $card['signature'] }}" alt="Signature du titulaire">@endif</div>
                </div>
            </div>
            <div class="foot">Cette carte est strictement personnelle</div>
        </div>
        <div class="face">
            <div class="title">Carte d'étudiant des métiers</div>
            <div class="k" style="margin-top: 1.5mm">Établissement délivrant la formation</div>
            <div class="v">{{ $card['centre'] ?? '' }}</div>
            <div>{{ $card['address'] ?? '' }}</div>
            <div>{{ $card['city'] ?? '' }}</div>
            <div><span class="k">Téléphone :</span> {{ $card['phone'] ?? '' }}</div>
            <div style="margin-top: 1.5mm"><span class="k">Direction de l'établissement :</span> {{ $card['director'] ?? '' }}</div>
            <div class="stamp @if ($card['centre_signature'] === null) empty @endif">@if ($card['centre_signature'] !== null)<img src="{{ $card['centre_signature'] }}" alt="Signature du centre">@else Signature @endif</div>
            <div class="foot">Merci de retourner cette carte à l'adresse indiquée ci-dessus</div>
        </div>
    </div>
</body>
</html>
