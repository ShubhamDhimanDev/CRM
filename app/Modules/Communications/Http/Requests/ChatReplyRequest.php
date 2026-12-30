<?php

namespace App\Modules\Communications\Http\Requests;

use App\Modules\Communications\Models\ChatMessage;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An answer in a chat: a text, or an approved template with its values. The
 * controller checks who may answer.
 */
class ChatReplyRequest extends FormRequest
{
    private const int VALUE_MAX = 1000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'],
            'text' => ['required_without:template', 'prohibits:template', 'nullable', 'string', 'max:'.ChatMessage::TEXT_MAX],
            'template' => ['nullable', 'array:name,language'],
            'template.name' => ['required_with:template', 'string', 'max:512'],
            'template.language' => ['required_with:template', 'string', 'max:20'],
            'values' => ['nullable', 'list', 'max:50'],
            // WhatsApp refuses values with line breaks.
            'values.*' => ['required', 'string', 'max:'.self::VALUE_MAX, 'not_regex:/[\r\n\t]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['text' => __('message'), 'values.*' => __('value')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['text.required_without' => __('Write a message.'), 'values.*.not_regex' => __('Write this on one line.')];
    }
}
