<?php

namespace App\Modules\Catalogue\Http\Requests;

use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the shape of the bulk price dialog. `PriceChangeRules` checks
 * the value and `ListQuery` the filters. The controller authorises.
 */
class PriceChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The filters must be sent, also when there are none: without them the
     * change would silently be about the list as it opens.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'filters' => ['present', 'array'],
            'search' => ['nullable', 'string'],
            'target' => ['required', Rule::enum(PriceTarget::class)],
            'operation' => ['required', Rule::enum(PriceOperation::class)],
            'value' => ['required', 'string', 'max:30'],
            'previous_change_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array{filters: array<array-key, mixed>, search: string, target: PriceTarget, operation: PriceOperation, value: string}
     */
    public function change(): array
    {
        return [
            'filters' => $this->array('filters'),
            'search' => $this->string('search')->toString(),
            'target' => PriceTarget::from($this->string('target')->toString()),
            'operation' => PriceOperation::from($this->string('operation')->toString()),
            'value' => $this->string('value')->toString(),
        ];
    }

    public function previousChangeId(): ?int
    {
        return $this->filled('previous_change_id') ? $this->integer('previous_change_id') : null;
    }
}
