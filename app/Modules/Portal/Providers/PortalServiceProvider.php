<?php

namespace App\Modules\Portal\Providers;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Portal\Access\HoldOfErasedContact;
use App\Modules\Portal\Access\HoldOfMergedContact;
use App\Modules\Portal\Actions\HoldPortalEmail;
use App\Modules\Portal\Models\PortalEmailHold;
use App\Modules\Portal\Models\PortalSignIn;
use App\Modules\Portal\PortalModule;
use App\Modules\Portal\Queries\PortalEmailPanel;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class PortalServiceProvider extends ServiceProvider
{
    /**
     * Sign-in links one visitor can ask for.
     */
    private const int REQUESTS_PER_MINUTE = 5;

    private const int REQUESTS_PER_HOUR = 20;

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        Relation::enforceMorphMap([
            PortalSignIn::ALIAS => PortalSignIn::class,
            PortalEmailHold::ALIAS => PortalEmailHold::class,
        ]);

        $this->guardChangedAddresses();

        RateLimiter::for('portal-sign-in', fn (Request $request): array => [
            Limit::perMinute(self::REQUESTS_PER_MINUTE)->by('minute|'.$request->ip())->response($this->tooManyRequests(...)),
            Limit::perHour(self::REQUESTS_PER_HOUR)->by('hour|'.$request->ip())->response($this->tooManyRequests(...)),
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(PortalModule::class);
        });

        // The pages behind the link of a quote or invoice lead to the portal.
        Inertia::share('portalUrl', fn (): ?string => request()->is('p/*') && $this->app->make(ModuleRegistry::class)->isEnabled(PortalModule::key())
            ? route('portal.overview', absolute: false)
            : null);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [PortalSignIn::class]])->dailyAt('03:20')->onOneServer();
        });
    }

    /**
     * DES-0031 P13. Also while the portal is off, because it can be switched
     * on later.
     */
    private function guardChangedAddresses(): void
    {
        Contact::updated(function (Contact $contact): void {
            if ($contact->wasChanged('email_normalized')) {
                $user = Auth::user();
                $this->app->make(HoldPortalEmail::class)->changed($contact, $contact->getOriginal('email_normalized'), $user instanceof User ? $user : null);
            }
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(HoldOfMergedContact::class);
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(HoldOfErasedContact::class);
        });

        $this->callAfterResolving(ContactPanelRegistry::class, function (ContactPanelRegistry $panels): void {
            $panels->register(new ContactPanel(
                key: 'portal.email_hold',
                label: __('Customer portal'),
                module: PortalModule::key(),
                component: 'portal/email-hold',
                props: fn (Contact $contact, User $user): ?array => $this->app->make(PortalEmailPanel::class)->props($contact, $user),
                order: 5,
            ));
        });
    }

    private function tooManyRequests(): RedirectResponse
    {
        return to_route('portal.sign-in')->withErrors(['email' => __('Too many tries. Please wait a while and try again.')]);
    }
}
