{{-- Asks the user to let a Claude connect (DES-0014); shown by Passport. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('Connect Claude') }} - {{ config('app.name') }}</title>
        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <main class="flex min-h-svh items-center justify-center p-6">
            <div class="w-full max-w-md space-y-6 rounded-lg border bg-card p-6 text-sm text-card-foreground">
                <div class="space-y-2">
                    <h1 class="text-xl font-semibold">{{ __('Allow :name to use the admin panel of :brand?', ['name' => $client->name, 'brand' => config('app.name')]) }}</h1>
                    <p class="text-muted-foreground">{{ __('You are signed in as :email.', ['email' => $user->email]) }}</p>
                </div>

                <ul class="list-disc space-y-2 pl-5">
                    <li>{{ __('It can read and change every admin setting that you may change yourself, including users, bank details and connections.') }}</li>
                    <li>{{ __('What it reads is sent to the service you connect.') }}</li>
                    <li>{{ __('Its changes are in the audit log under your name.') }}</li>
                    <li>{{ __('You can disconnect it at any time under Admin, Claude.') }}</li>
                </ul>

                <p class="rounded-md bg-muted p-3">
                    {{ __('Afterwards you go to:') }}
                    <strong class="break-all">{{ parse_url($request->query('redirect_uri', $client->redirect_uris[0] ?? ''), PHP_URL_HOST) }}</strong>.
                    {{ __('Only allow this if you started it yourself just now.') }}
                </p>

                <div class="flex gap-3">
                    <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="h-10 w-full rounded-md border bg-background px-4 font-medium hover:bg-accent">{{ __('Cancel') }}</button>
                    </form>
                    <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                        @csrf
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="h-10 w-full rounded-md bg-primary px-4 font-medium text-primary-foreground hover:bg-primary/90">{{ __('Allow') }}</button>
                    </form>
                </div>
            </div>
        </main>
    </body>
</html>
