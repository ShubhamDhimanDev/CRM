<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\EmailService;
use Illuminate\Contracts\Container\Container;

/**
 * The email service in use, as adapters were registered for it (DES-0004 I1).
 */
class EmailServices
{
    public function __construct(private readonly Container $container) {}

    /**
     * Null when none is connected; emails then go through the mail server of
     * `.env`, and nobody reports what becomes of them.
     */
    public function active(): ?EmailService
    {
        foreach ($this->container->tagged(EmailService::class) as $service) {
            if ($service instanceof EmailService && $service->isAvailable()) {
                return $service;
            }
        }

        return null;
    }
}
