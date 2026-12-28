{{--
    Laravel's error pages (404, 419, 500 and so on) all extend this view. It
    reads nothing from the database or the built assets, so it also shows
    while either is unavailable.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title')</title>
        <style>
            :root {
                color-scheme: light dark;
                --from: #ebe9fb;
                --to: #d5e2f8;
                --shell: #f5f5f7;
                --text: #0b0b0c;
                --muted: #62626b;
                --button-text: #fff;
            }

            @media (prefers-color-scheme: dark) {
                :root {
                    --from: #08080a;
                    --to: #0d0d12;
                    --shell: #161618;
                    --text: #f5f5f7;
                    --muted: #a9a9b3;
                    --button-text: #0b0b0c;
                }
            }

            * {
                box-sizing: border-box;
            }

            body {
                display: flex;
                min-height: 100vh;
                min-height: 100svh;
                margin: 0;
                padding: 0.75rem;
                background: linear-gradient(160deg, var(--from), var(--to)) fixed;
                color: var(--text);
                font-family: Outfit, Figtree, ui-sans-serif, system-ui, sans-serif;
            }

            main {
                display: flex;
                flex: 1;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 1rem;
                padding: 2rem 1.5rem;
                border-radius: 2rem;
                background: var(--shell);
                text-align: center;
            }

            .code {
                margin: 0;
                font-size: clamp(5rem, 22vw, 11rem);
                font-weight: 200;
                line-height: 1;
                letter-spacing: -0.04em;
            }

            h1 {
                margin: 0;
                font-size: 1.25rem;
                font-weight: 500;
                overflow-wrap: anywhere;
            }

            a {
                display: inline-flex;
                align-items: center;
                height: 2.75rem;
                margin-top: 1rem;
                padding: 0 1.5rem;
                border-radius: 999px;
                background: var(--text);
                color: var(--button-text);
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: none;
            }

            a:focus-visible {
                outline: 3px solid var(--text);
                outline-offset: 3px;
            }
        </style>
    </head>
    <body>
        <main>
            <p class="code">@yield('code')</p>
            <h1>@yield('message')</h1>
            <a href="{{ url('/') }}">Go to the start page</a>
        </main>
    </body>
</html>
