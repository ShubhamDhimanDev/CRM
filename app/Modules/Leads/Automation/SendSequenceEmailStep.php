<?php

namespace App\Modules\Leads\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Data\ParamField;
use App\Modules\Automation\Enums\ParamFieldType;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\MessageText;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\EmailSequenceEmail;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule step that sends one email of a sequence (DES-0025, #54), with the
 * text as it is now. Left out when the email was removed, or when this deal
 * had it before.
 */
class SendSequenceEmailStep implements Action
{
    public const string KEY = 'leads.send_sequence_email';

    /**
     * The definition that says which merge fields the texts can use.
     */
    public const string TEMPLATE = 'sequence_email';

    public function __construct(private readonly SendCustomerMessage $sendCustomerMessage) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('Send an email of a sequence to the customer');
    }

    public function module(): string
    {
        return LeadsModule::key();
    }

    public function subjectTypes(): array
    {
        return [Deal::ALIAS];
    }

    public function paramRules(): array
    {
        return ['email_id' => ['required', 'integer']];
    }

    /**
     * Only to name the email in the log and on the deal page.
     */
    public function paramFields(array $params): array
    {
        $email = $this->email($params);

        return $email === null ? [] : [
            new ParamField('email_id', __('Email'), ParamFieldType::Select, [['value' => (string) $email->id, 'label' => $email->subject]]),
        ];
    }

    public function guard(Model $subject, array $params, array $context): bool
    {
        $email = $this->email($params);

        return $email !== null && $subject instanceof Deal && ! CustomerMessage::query()
            ->where('idempotency_key', $email->messageKey().$subject->id)
            ->where('status', '!=', MessageStatus::Skipped)
            ->exists();
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        $email = $this->email($params);

        if ($email === null || ! $subject instanceof Deal) {
            return;
        }

        $this->sendCustomerMessage->handle(new OutgoingMessage(
            template: self::TEMPLATE,
            subject: $subject,
            contact: $subject->contact,
            context: $subject,
            idempotencyKey: $email->messageKey().$subject->id,
            text: new MessageText($email->subject, $email->body),
        ));
    }

    /**
     * Null when it was removed from the sequence.
     *
     * @param  array<string, mixed>  $params
     */
    private function email(array $params): ?EmailSequenceEmail
    {
        return EmailSequenceEmail::query()->where('id', $params['email_id'] ?? null)->first();
    }
}
