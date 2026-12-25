<?php

namespace App\Modules\Leads\Http\Requests;

use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Pipelines\Actions\DealRules;
use App\Modules\Pipelines\Enums\DealPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The new-deal form's shape: an existing contact (`contact_id`) or the
 * details of one to match or create, then the deal. The Actions check the
 * details again and need a name, an email or a phone; the controller
 * authorises.
 */
class ManualLeadRequest extends FormRequest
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
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'title' => ['nullable', 'string', 'max:'.DealRules::TITLE_MAX],
            'value' => ['nullable', 'string', 'max:30'],
            'priority' => ['nullable', Rule::enum(DealPriority::class)],
            'pipeline_id' => ['nullable', 'integer', 'min:1'],
            'stage_id' => ['nullable', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:'.ManualEntryRules::BODY_MAX],
            'custom_fields' => ['sometimes', 'array'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*' => ['string', 'max:50'],
            'apply_assignment_rules' => ['sometimes', 'boolean'],
        ];
    }

    public function contactId(): ?int
    {
        return $this->id('contact_id');
    }

    public function toData(): LeadData
    {
        $customFields = $this->validated('custom_fields');
        $tags = $this->validated('tags');

        return new LeadData(
            contact: new ContactData(
                firstName: $this->text('first_name') ?? '',
                lastName: $this->text('last_name'),
                email: $this->text('email'),
                phone: $this->text('phone'),
                addressLine1: $this->text('address_line1'),
                addressLine2: $this->text('address_line2'),
                locality: $this->text('locality'),
                region: $this->text('region'),
                postcode: $this->text('postcode'),
                countryCode: $this->text('country_code'),
            ),
            contactId: $this->contactId(),
            title: $this->text('title') ?? '',
            value: $this->text('value'),
            priority: DealPriority::tryFrom($this->text('priority') ?? '') ?? DealPriority::Normal,
            pipelineId: $this->id('pipeline_id'),
            stageId: $this->id('stage_id'),
            customFields: is_array($customFields) ? $customFields : [],
            tags: is_array($tags) ? array_values(array_filter($tags, is_string(...))) : [],
            message: $this->text('message'),
            appliesAssignmentRules: $this->boolean('apply_assignment_rules'),
        );
    }

    /**
     * What was entered, without the empty fields.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return array_filter((array) $this->validated(), fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }

    private function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }

    private function id(string $key): ?int
    {
        $value = $this->validated($key);

        return is_numeric($value) ? (int) $value : null;
    }
}
