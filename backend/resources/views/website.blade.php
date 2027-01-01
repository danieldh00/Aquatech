<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0">
    {{-- The large photo at the top is a background, which the browser would only find after all stylesheets. --}}
    @isset($photo)
        <link rel="preload" as="image" href="{{ $photo }}" fetchpriority="high">
    @endisset
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@100;200;300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">
    {{-- The stylesheet of the old site, unchanged. The libraries come after it, as they did there. --}}
    <link rel="stylesheet" href="/css/style.css?v=6">
    @vite('src/website/app.ts')
    <link rel="icon" type="image/png" href="/img/favicon.png">
    @inject('settings', 'App\Domains\Website\Settings\WebsiteSettings')
    {{-- What may measure visitors, after they agreed (frontend/src/website/site/measuring.ts). A test address only asks. --}}
    @if ($analytics = $settings->get('google_analytics_id'))
        <meta name="measure-google-analytics" content="{{ $analytics }}">
    @endif
    @if ($clarity = $settings->get('microsoft_clarity_id'))
        <meta name="measure-clarity" content="{{ $clarity }}">
    @endif
    @if (\App\Domains\Website\WebsiteAddress::isReal(request()))
        <meta name="measure-live" content="1">
    @endif
    @inject('turnstile', 'App\Domains\Website\Forms\Turnstile')
    {{-- For the contact form (frontend/src/website/site/turnstile.ts). --}}
    @if ($turnstileKey = $turnstile->siteKey())
        <meta name="turnstile" content="{{ $turnstileKey }}">
    @endif
    {{-- App\Domains\Website\Pages\StructuredData: already safe to print here. --}}
    @isset($structuredData)
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endisset
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
