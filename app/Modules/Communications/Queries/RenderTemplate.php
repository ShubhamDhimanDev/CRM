<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\MalformedMergeTag;
use App\Modules\Communications\Data\MergeTag;
use App\Modules\Communications\Data\MergeText;
use App\Modules\Communications\Data\RenderedMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MergeFieldType;
use App\Modules\Notifications\Queries\MailBrandingQuery;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Fills a template with the values of records (DES-0008 "Templates and merge
 * fields"). It never runs what an admin entered: a text is Markdown and
 * merge tags, nothing else.
 */
class RenderTemplate
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MergeFieldProviderRegistry $fields,
        private readonly MergeValueFormatter $formatter,
        private readonly EmailBody $emailBody,
        private readonly MailBrandingQuery $branding,
        private readonly MarketingFooterQuery $marketingFooter,
    ) {}

    /**
     * @param  string  $key  A registered template
     * @param  string|null  $subject  Email only
     * @param  array<string, object>  $records  By namespace: `TemplateDefinition::recordsFor()`, plus any the sender adds
     * @param  bool  $withSamples  Print sample values where a record is missing, for a preview
     * @param  string|null  $note  Email only: plain text of the sender, above the text of the template
     * @param  string|null  $linkToken  Names the message in its unsubscribe link and the picture of an email; null for a preview, and for an SMS that can be answered
     * @param  bool  $tracksOpens  Email only: add the picture that tells when the email is opened
     *
     * @throws MalformedMergeTag when a tag is broken
     * @throws InvalidArgumentException when the template cannot use a field, or a record is missing
     */
    public function handle(string $key, ChannelType $channel, ?string $subject, string $body, array $records, bool $withSamples = false, ?string $note = null, ?string $linkToken = null, bool $tracksOpens = false): RenderedMessage
    {
        $template = $this->templates->get($key);
        $namespaces = $template->namespaces;
        $values = [];

        $value = function (MergeTag $tag) use ($namespaces, $records, $withSamples, &$values): string {
            $field = in_array($tag->namespace, $namespaces, true) ? $this->fields->field($tag->namespace, $tag->field) : null;

            if ($field === null) {
                throw new InvalidArgumentException("The template cannot use {$tag->source}.");
            }

            $values[$tag->namespace] ??= $this->valuesOf($tag->namespace, $records[$tag->namespace] ?? null, $withSamples);
            $text = $this->formatter->format($field, $values[$tag->namespace][$tag->field] ?? null);

            return $text === '' ? $tag->fallback : $text;
        };

        $content = MergeText::parse($body);

        if ($channel !== ChannelType::Email) {
            return new RenderedMessage(null, null, implode("\n", array_filter([
                trim($content->fill($value)),
                $template->isMarketing ? $this->marketingFooter->forSms($linkToken) : '',
            ])));
        }

        $title = Str::squish(MergeText::parse((string) $subject)->fill($value));
        $branding = $this->branding->current();
        $note = trim((string) $note);
        $footer = $template->isMarketing ? $this->marketingFooter->handle($linkToken) : null;

        return new RenderedMessage(
            subject: $title,
            html: view('mail.messages.customer', [
                'title' => $title,
                'branding' => $branding,
                'note' => $note,
                'footer' => $footer,
                'openedUrl' => $tracksOpens && $linkToken !== null ? route('communications.opened', ['token' => $linkToken]) : null,
                'html' => $this->emailBody->html($content, $value, fn (MergeTag $tag): MergeFieldType => $this->fields->field($tag->namespace, $tag->field)->type ?? MergeFieldType::Text),
            ])->render(),
            text: implode("\n\n-- \n", array_filter([
                implode("\n\n", array_filter([$note, $this->emailBody->text($content, $value)], fn (string $part): bool => $part !== '')),
                (string) $branding->footerText,
                $footer === null ? '' : $footer->sender."\n".__('Unsubscribe from emails like this: :url', ['url' => $footer->unsubscribeUrl]),
            ], fn (string $part): bool => $part !== '')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function valuesOf(string $namespace, ?object $record, bool $withSamples): array
    {
        $provider = $this->fields->provider($namespace);
        $class = $provider::recordClass();

        if ($class !== null && $record === null && $withSamples) {
            return $provider->samples();
        }

        if ($class !== null && ! $record instanceof $class) {
            throw new InvalidArgumentException("The merge fields [{$namespace}] need a record of {$class}.");
        }

        return $provider->values($class === null ? null : $record);
    }
}
