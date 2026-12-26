<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\RenderedMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;

/**
 * The templates an email to a customer can start from: those with an email
 * text that are about this kind of record.
 */
class ComposerTemplates
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly ActiveTemplate $activeTemplate,
        private readonly RenderTemplate $renderTemplate,
    ) {}

    /**
     * @return list<array{value: string, label: string}>
     */
    public function for(Model $record): array
    {
        $choices = [];

        foreach ($this->templates->available() as $key => $template) {
            if ($record instanceof $template->subject && $this->activeTemplate->find($key, ChannelType::Email) !== null) {
                $choices[] = ['value' => $key, 'label' => __($template->label)];
            }
        }

        return $choices;
    }

    /**
     * Its text for this record; null when it cannot be used for it.
     */
    public function render(string $key, Model $record, Contact $contact): ?RenderedMessage
    {
        $template = $this->templates->available()[$key] ?? null;
        $text = $this->activeTemplate->find($key, ChannelType::Email);

        if ($template === null || $text === null || ! $record instanceof $template->subject) {
            return null;
        }

        return $this->renderTemplate->handle($key, ChannelType::Email, $text->subject, $text->body, [
            ...$template->recordsFor($record),
            'contact' => $contact,
        ]);
    }
}
