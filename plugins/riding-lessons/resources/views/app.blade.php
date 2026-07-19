<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#166534">
    <title>Reitstunde</title>
    <link rel="manifest" href="/lessons/manifest.webmanifest">
    <link rel="icon" href="/lessons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/lessons/icon.svg">
    @if ($assets['js'])
        @foreach ($assets['css'] as $css)
            <link rel="stylesheet" href="{{ $css }}">
        @endforeach
        <script type="module" src="{{ $assets['js'] }}" defer></script>
    @endif
</head>
<body>
    <div id="app"></div>
    <script id="rl-bootstrap" type="application/json">@json($bootstrap)</script>
    @unless ($assets['js'])
        <p style="font-family: sans-serif; padding: 2rem; text-align: center;">
            Frontend build missing — run <code>pnpm install && pnpm build</code>
            inside <code>plugins/riding-lessons/</code>.
        </p>
    @endunless
</body>
</html>
