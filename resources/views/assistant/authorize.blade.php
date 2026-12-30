{{-- Asks the user to let a Claude connect (DES-0014); shown by Passport. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('Connect Claude') }} - {{ config('app.name') }}</title>
        {{-- The same system dark mode check as app.blade.php --}}
        <script nonce="{{ Vite::cspNonce() }}">
            if ('{{ $appearance ?? 'system' }}' === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.classList.add('dark');
            }
        </script>
        @fonts
        @vite(['resources/css/app.css'])
        <style id="brand-tokens">{{ app(\App\Modules\Platform\Queries\BrandAssets::class)->props()['themeCss'] }}</style>
    </head>
    <body class="font-sans text-foreground antialiased">
        <main class="flex min-h-svh items-center justify-center p-4 md:p-10">
            <div class="w-full max-w-md animate-rise-in space-y-6 rounded-3xl bg-card p-7 text-sm text-card-foreground shadow-floating sm:p-10">
                <div class="space-y-2">
                    <h1 class="text-display text-3xl break-words">{{ __('Allow :name to use :brand?', ['name' => $client->name, 'brand' => config('app.name')]) }}</h1>
                    <p class="text-muted-foreground">{{ __('You are signed in as :email.', ['email' => $user->email]) }}</p>
                </div>

                <ul class="list-disc space-y-2 pl-5">
                    <li>{{ __('It can read and change every record that you may yourself, such as contacts, deals, invoices and bookings, and send quotes, invoices and emails to customers.') }}</li>
                    <li>{{ __('It can also read and change every admin setting that you may, including users, bank details and connections.') }}</li>
                    <li>{{ __('What it reads is sent to the service you connect.') }}</li>
                    <li>{{ __('Its changes are in the audit log under your name.') }}</li>
                    <li>{{ __('You can disconnect it at any time under Admin, Claude.') }}</li>
                </ul>

                <p class="rounded-2xl bg-muted p-4">
                    {{ __('Afterwards you go to:') }}
                    <strong class="break-all">{{ parse_url($request->query('redirect_uri', $client->redirect_uris[0] ?? ''), PHP_URL_HOST) }}</strong>.
                    {{ __('Only allow this if you started it yourself just now.') }}
                </p>

                <div class="flex gap-3">
                    <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="h-10 w-full rounded-full border border-input bg-card px-5 font-medium outline-none transition-[color,background-color,scale] duration-150 focus-visible:ring-[3px] focus-visible:ring-ring/50 active:scale-[0.97] hover:bg-accent">{{ __('Cancel') }}</button>
                    </form>
                    <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                        @csrf
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="h-10 w-full rounded-full bg-primary px-5 font-medium text-primary-foreground outline-none transition-[color,background-color,scale] duration-150 focus-visible:ring-[3px] focus-visible:ring-ring/50 active:scale-[0.97] hover:bg-primary/85">{{ __('Allow') }}</button>
                    </form>
                </div>
            </div>
        </main>
    </body>
</html>
