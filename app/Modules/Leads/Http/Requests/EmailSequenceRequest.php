<?php

namespace App\Modules\Leads\Http\Requests;

use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Leads\Actions\SaveEmailSequence;
use App\Modules\Leads\Data\EmailSequenceData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An email sequence with all its emails. `SaveEmailSequence` checks the texts,
 * the stage and that the emails belong to the sequence.
 */
class EmailSequenceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.SaveEmailSequence::NAME_MAX],
            'stage_id' => ['required', 'integer'],
            'stops_on_reply' => ['boolean'],
            'emails' => ['required', 'array', 'list', 'max:'.SaveEmailSequence::EMAILS_MAX],
            'emails.*' => ['array'],
            'emails.*.id' => ['nullable', 'integer'],
            'emails.*.wait_value' => ['required', 'integer', 'min:0'],
            'emails.*.wait_unit' => ['required', Rule::enum(OffsetUnit::class)->only([OffsetUnit::Hours, OffsetUnit::Days])],
            'emails.*.send_at' => ['nullable', 'date_format:H:i'],
            'emails.*.subject' => ['nullable', 'string'],
            'emails.*.body' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stage_id.*' => __('Choose a stage from the list.'),
            'emails.required' => __('Add at least one email.'),
            'emails.*.wait_value.*' => __('Enter a whole number.'),
            'emails.*.send_at.date_format' => __('Enter a time, such as 09:00.'),
        ];
    }

    public function sequenceData(): EmailSequenceData
    {
        $emails = [];

        foreach (array_keys($this->array('emails')) as $index) {
            $email = "emails.{$index}";

            $emails[] = [
                'id' => $this->filled("{$email}.id") ? $this->integer("{$email}.id") : null,
                'wait_value' => $this->integer("{$email}.wait_value"),
                'wait_unit' => $this->string("{$email}.wait_unit")->toString(),
                'send_at' => $this->filled("{$email}.send_at") ? $this->string("{$email}.send_at")->toString() : null,
                'subject' => $this->string("{$email}.subject")->toString(),
                'body' => $this->string("{$email}.body")->toString(),
            ];
        }

        return new EmailSequenceData(
            name: $this->string('name')->toString(),
            stageId: $this->integer('stage_id'),
            stopsOnReply: $this->boolean('stops_on_reply', true),
            emails: $emails,
        );
    }
}
