<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Communications\Actions\MessageTemplateRules;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Leads\Automation\SendSequenceEmailStep;
use App\Modules\Leads\Data\EmailSequenceData;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Models\EmailSequenceEmail;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes an email sequence and its automation rule (DES-0025, #54).
 * A new one is switched off. Emails that wait already keep their time and are
 * sent with the text as it is then; those of a removed email are left out.
 * Audited through `RecordsAudit`. The caller authorises
 * `leads.email_sequence.update`.
 */
class SaveEmailSequence
{
    public const int NAME_MAX = 100;

    public const int EMAILS_MAX = 10;

    /**
     * Ten days in hours, two years in days.
     */
    private const array WAIT_MAX = [OffsetUnit::Hours->value => 240, OffsetUnit::Days->value => 730];

    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MessageTemplateRules $texts,
        private readonly PlanEmailSequence $planEmailSequence,
    ) {}

    /**
     * @throws ValidationException keyed like the form, such as `emails.0.subject`
     */
    public function handle(User $actor, ?EmailSequence $sequence, EmailSequenceData $data): EmailSequence
    {
        $name = trim($data->name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        if ($data->emails === [] || count($data->emails) > self::EMAILS_MAX) {
            throw ValidationException::withMessages(['emails' => __('A sequence has 1 to :max emails.', ['max' => self::EMAILS_MAX])]);
        }

        $emails = [];

        foreach ($data->emails as $index => $email) {
            $emails[] = $this->email($index, $email);
        }

        usort($emails, fn (array $a, array $b): int => $this->hours($a) <=> $this->hours($b));

        return DB::transaction(function () use ($actor, $sequence, $data, $name, $emails): EmailSequence {
            $sequence = $sequence === null
                ? new EmailSequence(['is_active' => false])
                : EmailSequence::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($sequence->id);

            $this->ensureStageCanStart($data->stageId, $sequence);
            $sequence->fill(['name' => $name, 'stage_id' => $data->stageId, 'stops_on_reply' => $data->stopsOnReply])->save();
            $this->storeEmails($sequence, $emails);
            $this->planEmailSequence->handle($actor, $sequence);

            return $sequence;
        });
    }

    /**
     * @param  array{id: int|null, wait_value: int, wait_unit: string, send_at: string|null, subject: string, body: string}  $email
     * @return array{id: int|null, wait_value: int, wait_unit: OffsetUnit, send_at: string|null, subject: string, body: string}
     *
     * @throws ValidationException
     */
    private function email(int $index, array $email): array
    {
        $unit = OffsetUnit::tryFrom($email['wait_unit']);
        $max = $unit === null ? null : (self::WAIT_MAX[$unit->value] ?? null);

        if ($unit === null || $max === null) {
            throw ValidationException::withMessages(["emails.{$index}.wait_unit" => __('Choose hours or days.')]);
        }

        if ($email['wait_value'] < 0 || $email['wait_value'] > $max) {
            throw ValidationException::withMessages(["emails.{$index}.wait_value" => __('Enter a number from 0 to :max.', ['max' => $max])]);
        }

        $template = $this->templates->get(SendSequenceEmailStep::TEMPLATE);

        try {
            $subject = (string) $this->texts->subject($template, ChannelType::Email, $email['subject']);
            $body = $this->texts->body($template, ChannelType::Email, $email['body']);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (string $field): string => "emails.{$index}.{$field}", array_keys($exception->errors())),
                $exception->errors(),
            ));
        }

        return [
            'id' => $email['id'],
            'wait_value' => $email['wait_value'],
            'wait_unit' => $unit,
            'send_at' => $unit === OffsetUnit::Days ? $email['send_at'] : null,
            'subject' => $subject,
            'body' => $body,
        ];
    }

    /**
     * @param  array{wait_value: int, wait_unit: OffsetUnit, ...}  $email
     */
    private function hours(array $email): int
    {
        return $email['wait_value'] * ($email['wait_unit'] === OffsetUnit::Hours ? 1 : 24);
    }

    /**
     * A stage that was archived since may stay; a new choice may not be one.
     *
     * @throws ValidationException keyed `stage_id`
     */
    private function ensureStageCanStart(int $stageId, EmailSequence $sequence): void
    {
        $canStart = PipelineStage::query()
            ->whereKey($stageId)
            ->whereNull('archived_at')
            ->whereHas('pipeline', fn ($pipeline) => $pipeline->whereNull('archived_at'))
            ->exists();

        if (! $canStart && $sequence->stage_id !== $stageId) {
            throw ValidationException::withMessages(['stage_id' => __('Choose a stage from the list.')]);
        }
    }

    /**
     * @param  list<array{id: int|null, wait_value: int, wait_unit: OffsetUnit, send_at: string|null, subject: string, body: string}>  $emails
     *
     * @throws ValidationException when an id is not one of this sequence
     */
    private function storeEmails(EmailSequence $sequence, array $emails): void
    {
        $current = $sequence->emails()->get()->keyBy('id');
        $kept = array_filter(array_column($emails, 'id'), fn (?int $id): bool => $id !== null);

        if (count(array_unique($kept)) !== count($kept) || array_any($kept, fn (int $id): bool => ! $current->has($id))) {
            throw ValidationException::withMessages(['emails' => __('This sequence was changed meanwhile. Reload the page and try again.')]);
        }

        // One by one, so each removal is audited.
        $current->except($kept)->each(fn (EmailSequenceEmail $email) => $email->delete());

        foreach ($emails as $index => $values) {
            $id = $values['id'];
            unset($values['id']);
            $email = $id === null ? new EmailSequenceEmail(['email_sequence_id' => $sequence->id]) : $current->get($id);
            $email?->fill([...$values, 'position' => $index + 1])->save();
        }
    }
}
