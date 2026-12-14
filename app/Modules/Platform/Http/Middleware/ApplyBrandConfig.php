<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts the brand into the framework's runtime config (DES-0002 S6):
 * `app.name`, `mail.from.name`, `mail.reply_to` and the app locale come from
 * settings, so framework mail templates and notifications show the brand.
 *
 * Runs first in the `web` group and, through
 * `Listeners\ApplyBrandConfigToQueuedJob`, before every queued job. `.env`
 * values are only the fallback when nothing is set.
 */
class ApplyBrandConfig
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Application $app,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->apply();

        return $next($request);
    }

    public function apply(): void
    {
        $brand = $this->settings->get(BrandSettings::class);
        $email = $this->settings->get(EmailSettings::class);
        $fromName = $email->fromNameFor($brand);

        config([
            'app.name' => $brand->name(),
            'mail.from.name' => $fromName,
            'mail.reply_to' => $email->reply_to === null ? null : ['address' => $email->reply_to, 'name' => $fromName],
        ]);

        if ($this->app->resolved('mail.manager')) {
            $this->app->make('mail.manager')->forgetMailers();
        }

        $this->app->setLocale($this->settings->get(RegionalSettings::class)->locale);
    }
}
