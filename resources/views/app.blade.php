<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css (--canvas-from) --}}
        <style>
            html {
                background-color: #ebe9fb;
            }

            html.dark {
                background-color: #08080a;
            }
        </style>

        {{-- Brand favicon and theme tokens (DES-0002 "Branding delivery to the frontend"); the starter files are the fallback --}}
        @php($brand = $page['props']['brand'] ?? [])
        @if (! empty($brand['faviconUrl']))
            <link rel="icon" href="{{ $brand['faviconUrl'] }}" type="image/png">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @endif
        <link rel="apple-touch-icon" href="{{ $brand['appleTouchIconUrl'] ?? '/apple-touch-icon.png' }}">
        {{-- The installed app (TASK-0035); iPhones take the name under the icon from the second line --}}
        <link rel="manifest" href="{{ route('platform.web_manifest', absolute: false) }}">
        <meta name="apple-mobile-web-app-title" content="{{ $brand['name'] ?? '' }}">
        @if (! empty($brand['colours']['primary']))
            <meta name="theme-color" content="{{ $brand['colours']['primary'] }}">
        @endif

        @include('partials.splash-style')

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- Hex colours only (validated twice), escaped; the client keeps it current on later visits --}}
        <style id="brand-tokens">{{ $brand['themeCss'] ?? '' }}</style>
        <x-inertia::head>
            <title>{{ $brand['name'] ?? '' }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        @include('partials.splash')
        <x-inertia::app />
    </body>
</html>
