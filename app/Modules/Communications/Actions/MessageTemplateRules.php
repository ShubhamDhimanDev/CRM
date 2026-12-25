<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Data\MalformedMergeTag;
use App\Modules\Communications\Data\MergeTag;
use App\Modules\Communications\Data\MergeText;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MergeFieldType;
use Illuminate\Validation\ValidationException;

/**
 * What a template must fulfil to be saved or previewed (DES-0008 "Validation
 * on save").
 */
class MessageTemplateRules
{
    public const int NAME_MAX = 100;

    public const int SUBJECT_MAX = 255;

    /**
     * Fits the column in any script.
     */
    public const int EMAIL_BODY_MAX = 10_000;

    public const int SMS_BODY_MAX = 1_000;

    public function __construct(private readonly MergeFieldProviderRegistry $fields) {}

    /**
     * @throws ValidationException keyed `name`
     */
    public function name(string $name): string
    {
        return $this->text('name', $name, self::NAME_MAX);
    }

    /**
     * Null for a channel without subjects.
     *
     * @param  TemplateDefinition<*>  $template
     *
     * @throws ValidationException keyed `subject`
     */
    public function subject(TemplateDefinition $template, ChannelType $channel, ?string $subject): ?string
    {
        if ($channel !== ChannelType::Email) {
            return null;
        }

        $subject = $this->text('subject', (string) $subject, self::SUBJECT_MAX);

        if (preg_match('/[\r\n]/', $subject) === 1) {
            throw ValidationException::withMessages(['subject' => __('Write the subject on one line.')]);
        }

        $this->ensureTagsFit('subject', $template, $subject);

        return $subject;
    }

    /**
     * @param  TemplateDefinition<*>  $template
     *
     * @throws ValidationException keyed `body`
     */
    public function body(TemplateDefinition $template, ChannelType $channel, string $body): string
    {
        $body = $this->text('body', str_replace(["\r\n", "\r"], "\n", $body), $channel === ChannelType::Email ? self::EMAIL_BODY_MAX : self::SMS_BODY_MAX);

        $this->ensureTagsFit('body', $template, $body);

        return $body;
    }

    private function text(string $field, string $text, int $max): string
    {
        $text = trim($text);

        if ($text === '' || mb_strlen($text) > $max) {
            throw ValidationException::withMessages([$field => __('Enter a text of at most :max characters.', ['max' => $max])]);
        }

        return $text;
    }

    /**
     * @param  TemplateDefinition<*>  $template
     *
     * @throws ValidationException naming the first wrong tag
     */
    private function ensureTagsFit(string $attribute, TemplateDefinition $template, string $text): void
    {
        try {
            $tags = MergeText::parse($text)->tags();
        } catch (MalformedMergeTag $exception) {
            throw ValidationException::withMessages([$attribute => $exception->getMessage()]);
        }

        $unknown = array_find($tags, fn (MergeTag $tag): bool => ! in_array($tag->namespace, $template->namespaces, true) || $this->fields->field($tag->namespace, $tag->field) === null);

        if ($unknown !== null) {
            throw ValidationException::withMessages([$attribute => __('This template has no field :tag Choose one from the list.', ['tag' => $unknown->source])]);
        }

        $this->ensureLinksLeadSomewhere($attribute, $text);
    }

    /**
     * Only a web address can be the target of a link; anything else would
     * give the customer a link that does not work.
     */
    private function ensureLinksLeadSomewhere(string $attribute, string $text): void
    {
        preg_match_all('/\]\(\s*(\{\{.*?\}\})/', $text, $targets);

        foreach ($targets[1] as $target) {
            foreach (MergeText::parse($target)->tags() as $tag) {
                if ($this->fields->field($tag->namespace, $tag->field)?->type !== MergeFieldType::Url) {
                    throw ValidationException::withMessages([$attribute => __('A link cannot lead to :tag because it is not a web address.', ['tag' => $tag->source])]);
                }
            }
        }
    }
}
