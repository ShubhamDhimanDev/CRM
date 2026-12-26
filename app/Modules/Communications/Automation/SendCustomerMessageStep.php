<?php

namespace App\Modules\Communications\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Data\ParamField;
use App\Modules\Automation\Enums\ParamFieldType;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Communications\Queries\MessageRoutes;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * The rule step "send a message to the customer" (DES-0008 "Phase 1
 * vocabulary"). It takes every record a template is about, and is skipped
 * when the template is about something else, is switched off, or the
 * customer cannot be reached.
 */
class SendCustomerMessageStep implements Action
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MessageRoutes $routes,
        private readonly MessageChannels $channels,
        private readonly SendCustomerMessage $sendCustomerMessage,
    ) {}

    public function key(): string
    {
        return 'communications.send_customer_message';
    }

    public function label(): string
    {
        return $this->channels->has(ChannelType::Sms)
            ? __('Send an email and SMS to the customer')
            : __('Send an email to the customer');
    }

    public function module(): string
    {
        return CommunicationsModule::key();
    }

    public function subjectTypes(): array
    {
        return array_values(array_unique(array_map(
            fn (TemplateDefinition $template): string => (new $template->subject)->getMorphClass(),
            $this->templates->all(),
        )));
    }

    public function paramRules(): array
    {
        return ['template' => ['required', 'string', Rule::in(array_keys($this->templates->all()))]];
    }

    public function paramFields(array $params): array
    {
        return [new ParamField('template', __('Message'), ParamFieldType::Select, $this->templateOptions($params['template'] ?? null))];
    }

    public function guard(Model $subject, array $params, array $context): bool
    {
        $template = $this->templates->get($params['template']);

        return $subject instanceof $template->subject
            && $this->routes->to($template->key, $this->contactOf($template, $subject)) !== [];
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $template = $this->templates->get($params['template']);
        $deal = $template->recordsFor($subject)['deal'] ?? null;

        $this->sendCustomerMessage->handle(new OutgoingMessage(
            template: $template->key,
            subject: $subject,
            contact: $this->contactOf($template, $subject),
            context: $deal instanceof Model ? $deal : $subject,
            idempotencyKey: $context->idempotencyKey,
        ));
    }

    /**
     * The messages about the same kind of record as the chosen one, because
     * the step runs for nothing else.
     *
     * @return list<array{value: string, label: string}>
     */
    private function templateOptions(mixed $chosen): array
    {
        $current = is_string($chosen) && $this->templates->has($chosen) ? $this->templates->get($chosen) : null;
        $options = [];

        foreach ([...$this->templates->available(), ...($current === null ? [] : [$current->key => $current])] as $template) {
            if ($current === null || $template->subject === $current->subject) {
                $options[] = ['value' => $template->key, 'label' => __($template->label)];
            }
        }

        return $options;
    }

    /**
     * @param  TemplateDefinition<*>  $template
     *
     * @throws InvalidArgumentException when the template names no contact
     */
    private function contactOf(TemplateDefinition $template, Model $subject): Contact
    {
        $contact = $template->recordsFor($subject)['contact'] ?? null;

        return $contact instanceof Contact ? $contact : throw new InvalidArgumentException("Template [{$template->key}] gives no contact.");
    }
}
