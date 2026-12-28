@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? config('app.name') }}</title>
    @php($cspNonce = \Illuminate\Support\Facades\Vite::cspNonce())
    <script @if ($cspNonce) nonce="{{ $cspNonce }}" @endif>
        (() => {
            let theme = 'system';

            try {
                const stored = window.localStorage.getItem('oathost.theme');

                if (stored === 'light' || stored === 'dark') {
                    theme = stored;
                }
            } catch (error) {}

            document.documentElement.dataset.theme = theme;
        })();
    </script>
    <link rel="preload" href="/fonts/instrument-sans.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/plus-jakarta-sans.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-surface font-body text-on-surface antialiased">
    {{ $slot }}
    <x-ui.loading.page-overlay />
    @livewireScripts
</body>
</html>
