<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Communications\Actions\MessageTemplateRules;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\RenderedMessage;
use App\Modules\Communications\Enums\ChannelType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Shows an unsaved text as the customer would get it (DES-0008 "Preview"):
 * with sample values, or with a record the user may view.
 */
class PreviewTemplate
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MessageTemplateRules $rules,
        private readonly RenderTemplate $renderTemplate,
    ) {}

    /**
     * @param  string  $key  A registered template
     * @param  Model|null  $record  What the template is about, for example a quote; null prints samples
     * @param  string  $permission  Who may edit this text; a page of another module names its own
     *
     * @throws AuthorizationException when the user may not edit templates or not view the record
     * @throws ValidationException keyed `subject` or `body`
     */
    public function handle(User $user, string $key, ChannelType $channel, ?string $subject, string $body, ?Model $record = null, string $permission = SaveMessageTemplate::PERMISSION): RenderedMessage
    {
        Gate::forUser($user)->authorize($permission);

        if ($record !== null) {
            Gate::forUser($user)->authorize('view', $record);
        }

        $template = $this->templates->get($key);

        return $this->renderTemplate->handle(
            $key,
            $channel,
            $this->rules->subject($template, $channel, $subject),
            $this->rules->body($template, $channel, $body),
            $record === null ? [] : $template->recordsFor($record),
            withSamples: true,
        );
    }
}
