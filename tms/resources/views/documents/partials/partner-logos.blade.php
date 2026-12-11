{{--
    The partner logos chosen at the issue (DocumentPdf::partners): a quiet
    band under the header, logos at the same height, no frame. Images are
    data URIs only (the CSP forbids any fetch); names escaped.
    Parameter: $partners (list of {name, src}, may be absent).
--}}
@if (! empty($partners))
    <div class="partners" style="display: flex; flex-wrap: wrap; align-items: center; gap: 14pt; margin-top: 10pt; padding: 6pt 0; border-top: 0.5pt solid #e4e7eb; border-bottom: 0.5pt solid #e4e7eb;">
        <span style="font-size: 7.5pt; color: #52606d; text-transform: uppercase; letter-spacing: 0.5pt;">Partenaires</span>
        @foreach ($partners as $partner)
            <img src="{{ $partner['src'] }}" alt="{{ $partner['name'] }}" style="max-height: 28pt; max-width: 110pt; object-fit: contain;">
        @endforeach
    </div>
@endif
