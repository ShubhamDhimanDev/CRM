<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\MessageTemplate;

/**
 * The text a template is sent with: none while it is switched off or
 * archived, was never written, or its module is switched off.
 */
class ActiveTemplate
{
    public function __construct(private readonly TemplateRegistry $templates) {}

    public function find(string $key, ChannelType $channel): ?MessageTemplate
    {
        if (! isset($this->templates->available()[$key])) {
            return null;
        }

        return MessageTemplate::query()
            ->where('key', $key)
            ->where('channel', $channel)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->first();
    }
}
