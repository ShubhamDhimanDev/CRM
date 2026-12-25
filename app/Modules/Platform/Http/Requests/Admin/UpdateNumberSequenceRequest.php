<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Actions\UpdateNumberSequence;
use App\Modules\Platform\Enums\ResetPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How a kind of document is numbered. `UpdateNumberSequence` checks what the
 * pattern may hold and that the next number only goes up.
 */
class UpdateNumberSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(UpdateNumberSequence::PERMISSION) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pattern' => ['required', 'string', 'max:100'],
            'reset_period' => ['required', Rule::enum(ResetPeriod::class)],
            'next_number' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function pattern(): string
    {
        return $this->string('pattern')->toString();
    }

    public function resetPeriod(): ResetPeriod
    {
        return $this->enum('reset_period', ResetPeriod::class) ?? ResetPeriod::Never;
    }

    /**
     * Null leaves the counter as it is.
     */
    public function nextNumber(): ?int
    {
        return $this->filled('next_number') ? $this->integer('next_number') : null;
    }
}
