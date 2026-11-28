<!DOCTYPE html>
<html lang="{{ request()->route('locale') ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Look up who registered a domain: WHOIS and RDAP records, DNS, expiry dates and registrar contacts. Single and bulk lookups.">
    <meta name="theme-color" content="#f6f7fa">
    @php($localizedPage = request()->is('*/docs') ? '/docs' : '')
    @foreach (['en', 'tr', 'es', 'zh', 'ar', 'pt', 'fr'] as $locale)
        <link rel="alternate" hreflang="{{ $locale }}" href="{{ url('/'.$locale.$localizedPage) }}" data-locale-alternate>
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ url('/en'.$localizedPage) }}" data-locale-alternate>
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <script>window.apiConfig = @json(\App\Http\Support\PublicApiConfig::toArray());</script>
    @fonts
    <title>{{ config('app.name', 'WhoisScope') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-ink">
    <div id="app"></div>
</body>
</html>
