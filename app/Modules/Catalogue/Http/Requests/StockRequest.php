<?php

namespace App\Modules\Catalogue\Http\Requests;

use App\Modules\Catalogue\Enums\StockMovementKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the shape of a change of the stock; `ChangeStock` checks the
 * values. The controller authorises.
 */
class StockRequest extends FormRequest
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
            'kind' => ['required', Rule::enum(StockMovementKind::class)->only(StockMovementKind::byHand())],
            'quantity' => ['required', 'string'],
            'note' => ['nullable', 'string'],
            'low_at' => ['sometimes', 'nullable', 'string'],
        ];
    }

    public function kind(): StockMovementKind
    {
        return StockMovementKind::from($this->string('kind')->toString());
    }

    public function text(string $key): ?string
    {
        return is_string($value = $this->validated($key)) ? $value : null;
    }
}
