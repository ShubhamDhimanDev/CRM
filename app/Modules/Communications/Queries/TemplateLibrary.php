<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\MergeField;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Illuminate\Support\Str;

/**
 * The messages to customers as the admin pages show them (DES-0008
 * "Templates and merge fields"). Those of a switched-off module are hidden.
 */
class TemplateLibrary
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MergeFieldProviderRegistry $fields,
        private readonly ModuleRegistry $modules,
        private readonly MessageChannels $channels,
    ) {}

    /**
     * By module, then as registered; one row per channel, also when nobody
     * wrote its text yet. An SMS without a text is left out while no SMS
     * service is connected.
     *
     * @return list<array{module: string, templates: list<array{key: string, channel: string, channelLabel: string, label: string, subject: string|null, hasText: bool, isActive: bool}>}>
     */
    public function handle(): array
    {
        $texts = MessageTemplate::query()->get()->keyBy(fn (MessageTemplate $text): string => "{$text->key}:{$text->channel->value}");
        $groups = [];

        foreach ($this->templates->available() as $template) {
            foreach ($template->channels as $channel) {
                $text = $texts->get("{$template->key}:{$channel->value}");

                if ($text === null && ! $this->channels->has($channel)) {
                    continue;
                }

                $groups[$template->module][] = [
                    'key' => $template->key,
                    'channel' => $channel->value,
                    'channelLabel' => __($channel->label()),
                    'label' => __($template->label),
                    'subject' => $text?->subject,
                    'hasText' => $text !== null,
                    'isActive' => $text !== null && $text->is_active,
                ];
            }
        }

        $library = [];

        foreach ($groups as $module => $templates) {
            $library[] = ['module' => __($this->modules->label($module)), 'templates' => $templates];
        }

        return $library;
    }

    /**
     * The merge fields the template can use, as their tags.
     *
     * @param  TemplateDefinition<*>  $template
     * @return list<array{label: string, fields: list<array{tag: string, label: string}>}>
     */
    public function mergeFields(TemplateDefinition $template): array
    {
        return array_map(fn (string $namespace): array => [
            'label' => __(Str::headline($namespace)),
            'fields' => array_map(
                fn (MergeField $field): array => ['tag' => "{{ {$namespace}.{$field->key} }}", 'label' => __($field->label)],
                $this->fields->provider($namespace)::fields(),
            ),
        ], $template->namespaces);
    }
}
