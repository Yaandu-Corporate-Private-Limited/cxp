<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($hideReferrer ?? false)
        <meta name="referrer" content="no-referrer">
    @endif
    <title>Yaandu CX</title>
    @vite('resources/js/main.ts')
    @foreach (\App\Http\ScreenAssets::modules(request()->is('sso/challenge') ? 'sso/challenge' : (request()->segment(1) ?? '')) as $module)
        <link rel="modulepreload" href="{{ $module }}" crossorigin>
    @endforeach
</head>
<body>
    <div id="app" data-enterprise-sso="{{ !empty($enterpriseSso) ? 'enabled' : 'disabled' }}"></div>
</body>
</html>
