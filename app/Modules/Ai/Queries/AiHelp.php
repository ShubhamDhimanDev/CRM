<?php

namespace App\Modules\Ai\Queries;

use App\Models\User;
use App\Modules\Ai\AiModule;
use App\Modules\Ai\Contracts\TextModel;
use App\Modules\Ai\Data\Settings\AiSettings;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Contracts\Container\Container;

/**
 * What a user may ask the AI service for now (DES-0045). The record itself is
 * checked by the caller.
 */
class AiHelp
{
    public const string PERMISSION = 'ai.text.use';

    public function __construct(
        private readonly Container $container,
        private readonly ModuleRegistry $modules,
        private readonly Settings $settings,
    ) {}

    /**
     * The connected service, as adapters were registered for it (DES-0004 I1).
     */
    public function service(): ?TextModel
    {
        foreach ($this->container->tagged(TextModel::class) as $service) {
            if ($service instanceof TextModel && $service->isAvailable()) {
                return $service;
            }
        }

        return null;
    }

    public function forSummaries(User $user): ?TextModel
    {
        return $this->isOpenTo($user) && $this->settings->get(AiSettings::class)->summaries ? $this->service() : null;
    }

    public function forDrafts(User $user): ?TextModel
    {
        return $this->isOpenTo($user) && $this->settings->get(AiSettings::class)->drafts ? $this->service() : null;
    }

    private function isOpenTo(User $user): bool
    {
        return $this->modules->isEnabled(AiModule::key()) && $user->can(self::PERMISSION);
    }
}
