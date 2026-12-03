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
</head>
<body>
    <div id="app" data-enterprise-sso="{{ !empty($enterpriseSso) ? 'enabled' : 'disabled' }}"></div>
</body>
</html>
