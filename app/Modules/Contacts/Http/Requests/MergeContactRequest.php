<?php

namespace App\Modules\Contacts\Http\Requests;

use App\Modules\Contacts\Data\MergeChoices;
use App\Modules\Contacts\Enums\MergeSide;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Which contact to merge into the one of the route, and whose values to
 * keep. The controller authorises `merge` on both.
 */
class MergeContactRequest extends FormRequest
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
            'contact' => ['required', 'integer'],
            'fields' => ['sometimes', 'array:'.implode(',', array_keys(MergeChoices::FIELDS))],
            'fields.*' => [Rule::enum(MergeSide::class)],
            'custom_fields' => ['sometimes', 'array'],
            'custom_fields.*' => [Rule::enum(MergeSide::class)],
        ];
    }

    public function choices(): MergeChoices
    {
        return new MergeChoices($this->sides('fields'), $this->sides('custom_fields'));
    }

    /**
     * @return array<string, MergeSide>
     */
    private function sides(string $key): array
    {
        $sides = [];

        foreach ((array) $this->validated($key, []) as $field => $side) {
            if (is_string($side)) {
                $sides[(string) $field] = MergeSide::from($side);
            }
        }

        return $sides;
    }
}
