<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\FormFieldDefinition;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Data\LeadSourceData;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Actions\PipelineKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a website form, or changes any lead source (DES-0007 K18). A new form
 * starts switched off; a source that is on keeps the fields it cannot do
 * without. Audited through `RecordsAudit`. The caller authorises
 * `leads.source.update`.
 *
 * The fields are stored twice: `field_map` for taking posts in, and
 * `options.fields` as a list for the embedded form, because MySQL does not
 * keep the order of JSON keys.
 */
class SaveLeadSource
{
    /** The options this Action sets; others, such as a client's own, stay. */
    private const array OPTIONS = ['fields', 'default_tags', 'default_channel', 'captcha', 'honeypot', 'allowed_origins', 'success_url', 'submit_label', 'keep_unfinished', 'consent_text', 'finder'];

    public function __construct(
        private readonly LeadSourceRules $rules,
        private readonly PipelineKeys $keys,
    ) {}

    /**
     * @param  LeadSource|null  $source  Null adds a form
     *
     * @throws ValidationException keyed `name`, `pipeline_id`, `fields…`, `field_map` or by option
     */
    public function handle(?User $actor, ?LeadSource $source, LeadSourceData $data): LeadSource
    {
        return DB::transaction(function () use ($source, $data): LeadSource {
            $source = $source === null
                ? $this->newForm($data->name)
                : LeadSource::query()->lockForUpdate()->findOrFail($source->id);

            $options = $this->rules->options($source, $data);
            $fields = $this->fields($source, $data, $options);

            $source->name = $this->rules->name($data->name);
            $source->pipeline_id = $this->rules->pipelineId($data->pipelineId, $source->pipeline_id);

            $fieldMap = array_column($fields, 'target', 'name');
            $options += $fields === [] ? [] : ['fields' => $this->shown($fields)];
            $options += array_diff_key($source->options ?? [], array_flip(self::OPTIONS));

            // Compared without the order of the keys, which MySQL changes, so
            // that saving the same again is not audited as a change.
            if (! $source->exists || self::sorted($source->field_map ?? []) !== self::sorted($fieldMap)) {
                $source->field_map = $fieldMap === [] ? null : $fieldMap;
            }

            if (! $source->exists || self::sorted($source->options ?? []) !== self::sorted($options)) {
                $source->options = $options;
            }

            if ($source->is_active) {
                $this->rules->ensureCanActivate($source);
            }

            $source->save();

            return $source;
        });
    }

    private function newForm(string $name): LeadSource
    {
        return new LeadSource([
            'key' => $this->keys->keyFor(null, $name, fn (string $key): bool => LeadSource::query()->where('key', $key)->exists(), 'form'),
            'type' => SourceType::Form,
            'public_key' => Str::random(CreateLeadSource::PUBLIC_KEY_LENGTH),
            'is_active' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<FormFieldDefinition>
     *
     * @throws ValidationException
     */
    private function fields(LeadSource $source, LeadSourceData $data, array $options): array
    {
        if ($source->isBuiltIn()) {
            return [];
        }

        $honeypot = $options['honeypot'] ?? null;

        return $this->rules->fields($data->fields, $source->field_map ?? [], is_string($honeypot) ? $honeypot : FormOptions::DEFAULT_HONEYPOT);
    }

    /**
     * @param  list<FormFieldDefinition>  $fields
     * @return list<array{name: string, label: string|null, required: bool}>
     */
    private function shown(array $fields): array
    {
        return array_map(fn (FormFieldDefinition $field): array => [
            'name' => $field->name,
            'label' => $field->label,
            'required' => $field->isRequired,
        ], $fields);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function sorted(array $values): array
    {
        $values = array_map(fn (mixed $value): mixed => is_array($value) ? self::sorted($value) : $value, $values);

        if (! array_is_list($values)) {
            ksort($values);
        }

        return $values;
    }
}
