<?php

namespace App\Modules\Communications\Database\PackSeeders;

use App\Modules\Communications\Actions\MessageTemplateRules;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * The `templates` pack section (DES-0006, DES-0008): the first texts of the
 * customer messages, record key = `<key>:<channel>`. A text that exists is
 * adopted as it is, and one whose template no module registered waits.
 */
class TemplatesSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly SaveMessageTemplate $saveMessageTemplate,
    ) {}

    public static function section(): string
    {
        return 'templates';
    }

    public static function module(): string
    {
        return CommunicationsModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:64', 'regex:/^[a-z][a-z0-9_]*$/D'],
            'channel' => ['required', 'string', 'in:'.implode(',', array_column(ChannelType::cases(), 'value'))],
            'name' => ['required', 'string', 'max:'.MessageTemplateRules::NAME_MAX],
            'subject' => ['required_if:channel,'.ChannelType::Email->value, 'string', 'max:'.MessageTemplateRules::SUBJECT_MAX],
            'body' => ['required', 'string', 'max:'.MessageTemplateRules::EMAIL_BODY_MAX],
        ];
    }

    public function recordKey(array $item): string
    {
        return $item['key'].':'.$item['channel'];
    }

    public function pendingReason(array $item): ?string
    {
        $key = (string) $item['key'];

        return $this->templates->has($key) ? null : "no module registered the template [{$key}]";
    }

    public function find(array $item): ?SeededRecord
    {
        $text = MessageTemplate::query()->where('key', $item['key'])->where('channel', $item['channel'])->first();

        return $text === null ? null : SeededRecord::of($text);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->saveMessageTemplate->handle(
            null,
            (string) $item['key'],
            ChannelType::from((string) $item['channel']),
            (string) $item['name'],
            isset($item['subject']) ? (string) $item['subject'] : null,
            (string) $item['body'],
        ));
    }
}
