<?php

namespace App\Modules\Communications\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The subject and text of a message, to save or preview. `MessageTemplateRules`
 * checks what they say.
 */
class TemplateTextRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'record' => ['nullable', 'integer'],
        ];
    }

    public function subject(): string
    {
        return $this->string('subject')->toString();
    }

    public function body(): string
    {
        return $this->string('body')->toString();
    }

    public function recordId(): ?int
    {
        return $this->filled('record') ? $this->integer('record') : null;
    }
}
