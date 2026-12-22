<?php

namespace App\Modules\Platform\Http\Requests;

use App\Modules\Platform\Enums\SavedViewVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a new saved view: its name, who sees it, and the list state in
 * the list address format (`filters`, `sort`, `columns`), which
 * `ListQuery::resolve()` checks against the list. The controller authorises
 * the list and sharing.
 */
class StoreSavedViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'visibility' => ['required', Rule::enum(SavedViewVisibility::class)],
            'filters' => ['nullable'],
            'sort' => ['nullable', 'string', 'max:110'],
            'columns' => ['nullable'],
        ];
    }

    public function visibility(): SavedViewVisibility
    {
        return SavedViewVisibility::from($this->string('visibility')->toString());
    }

    /**
     * The list state parts the request sends, as `ListQuery::resolve()`
     * reads them.
     *
     * @return array<string, mixed>
     */
    public function listInput(): array
    {
        return $this->only(['filters', 'sort', 'columns']);
    }
}
