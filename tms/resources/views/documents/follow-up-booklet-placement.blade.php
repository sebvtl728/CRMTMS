{{--
    Placement part of the follow-up booklet (Sessions\Booklets\PlacementPdf
    → Gotenberg), on the shared layout of the training documents (head,
    header, parties, grid tables, signature boxes). One section per
    placement. Every value is escaped with {{ }}: never {!! !!} here.
    Self-contained: inline styles, logo and drawings as data URIs.
--}}
@include('documents.partials.training-head')
<style>
    .placement { page-break-before: always; }
    .text { white-space: pre-line; }
    .signatures .state { margin-top: 6pt; }
    table.grid td.mark { width: 48pt; text-align: center; font-weight: 700; }
    table.grid tr.activity td { background: #f0f4f8; font-weight: 700; }
    table.grid tr.competence td { font-weight: 700; color: #52606d; }
    tr { page-break-inside: avoid; }
</style>
@include('documents.partials.training-header')

<div class="parties">
    <div>
        <div class="label">Stagiaire</div>
        <div class="name">{{ $trainee }}</div>
    </div>
    <div>
        <div class="label">Stages</div>
        @forelse ($placements as $p)
            <div class="name">{{ $p['label'] }}</div>
            <div class="muted small">Du {{ $p['from'] }} au {{ $p['to'] }}@if ($p['host']) · {{ $p['host'] }}@endif</div>
        @empty
            <div class="muted">-</div>
        @endforelse
    </div>
</div>

<section>
    <h2>Livret de stage</h2>
    <div class="text">Pour chaque stage : les activités décrites par le stagiaire, l'appréciation du tuteur, l'évaluation des compétences pendant le stage et les signatures.</div>
</section>

@foreach ($placements as $p)
    <section class="placement">
        <h2>{{ $p['label'] }} <span class="muted small">· du {{ $p['from'] }} au {{ $p['to'] }}</span></h2>
        <table class="grid">
            <tbody>
                <tr><td>Entreprise d'accueil</td><td>{{ $p['host'] ?? '-' }}</td></tr>
                <tr><td>Tuteur</td><td>{{ $p['tutor'] ?? '-' }}</td></tr>
            </tbody>
        </table>

        <h3>Activités du stagiaire</h3>
        <div class="text">{{ $p['missions'] ?? '' }}</div>

        <h3>Appréciation du tuteur</h3>
        <div class="text">{{ $p['appreciation'] ?? '' }}</div>

        @if (count($grid['types']) > 0)
            <h3>Compétences pendant le stage</h3>
            <p class="muted small">A : acquis · ECA : en cours d'acquisition · NA : non acquis.</p>
            <table class="grid">
                <thead><tr><th>Savoir-faire</th><th class="num">Stage</th></tr></thead>
                <tbody>
                @foreach ($grid['types'] as $i => $type)
                    <tr class="activity"><td colspan="2">Activité type {{ $i + 1 }} - {{ $type['title'] }}</td></tr>
                    @foreach ($type['competences'] as $cp)
                        <tr class="competence"><td colspan="2">{{ $cp['title'] }}</td></tr>
                        @foreach ($cp['skills'] as $skill)
                            <tr><td>{{ $skill['title'] }}</td><td class="mark">{{ $skill['placement'][$p['id']] ?? '' }}</td></tr>
                        @endforeach
                    @endforeach
                @endforeach
                </tbody>
            </table>
        @endif

        <div class="signatures">
            @foreach (['trainee' => 'Signature du stagiaire', 'tutor_signature' => 'Signature du tuteur'] as $key => $label)
                <div>
                    <div class="muted small">{{ $label }}</div>
                    @if ($p[$key]['drawing'])
                        <img src="{{ $p[$key]['drawing'] }}" alt="">
                    @endif
                    <div class="state small">
                        @if ($p[$key]['at'])
                            Signé en ligne {{ $p[$key]['name'] ? 'par '.$p[$key]['name'].' ' : '' }}le {{ $p[$key]['at'] }}
                        @elseif ($p[$key]['paper'])
                            Signé sur papier
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endforeach
</body>
</html>
