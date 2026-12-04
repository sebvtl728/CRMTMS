<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Lets the Vite dev client tag the <style> elements it injects with the CSP nonce. --}}
        <meta property="csp-nonce" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">

        {{-- Favicon: the logo of the default company once signed in (Brand), else the product's icons. --}}
        @php($brandLogo = $page['props']['brand']['logoUrl'] ?? null)
        @if ($brandLogo)
            <link rel="icon" href="{{ $brandLogo }}">
            <link rel="apple-touch-icon" href="{{ $brandLogo }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif

        <title inertia>{{ config('app.name', 'Octopus-ERP') }}</title>

        @routes(null, \Illuminate\Support\Facades\Vite::cspNonce())
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
