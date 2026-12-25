<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Contracts\AdLeadSource;
use App\Modules\Leads\Data\AdForm;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes a lead form of an ad platform a lead source (DES-0007 K18, #8): one
 * `ad_platform` source per form, known by its key, `{platform}_{form id}`.
 *
 * A new source is switched off and mapped as far as the questions tell:
 * usual questions go to the contact, every other one to the message, so no
 * answer is lost before an administrator looks at it. Of a known form only
 * questions the CRM had not seen are added; what the administrator changed
 * or removed stays that way. Audited through `RecordsAudit`.
 *
 * `options.ad_form` keeps the platform, the form's id and name, and the
 * names of the questions seen.
 */
class RegisterAdForm
{
    public const string OPTION = 'ad_form';

    public static function keyFor(string $platform, string $formId): string
    {
        return Str::limit($platform.'_'.preg_replace('/[^a-z0-9_]/', '_', strtolower($formId)), 64, '');
    }

    /**
     * `wasRecentlyCreated` on the result tells a new source from a known one.
     */
    public function handle(AdLeadSource $platform, AdForm $form): LeadSource
    {
        return DB::transaction(function () use ($platform, $form): LeadSource {
            $source = LeadSource::query()->createOrFirst(['key' => self::keyFor($platform->key(), $form->id)], [
                'name' => $this->name($platform, $form->id, $form->name),
                'type' => SourceType::AdPlatform,
                'is_active' => false,
                ...$this->fields($platform, $form, null),
            ]);

            if ($source->wasRecentlyCreated) {
                return $source;
            }

            $source = LeadSource::query()->lockForUpdate()->findOrFail($source->id);
            $known = $source->options[self::OPTION] ?? [];
            $knownQuestions = is_array($known) && is_array($known['questions'] ?? null) ? $known['questions'] : [];
            $isNamed = is_array($known) && isset($known['name']);
            $hasNewQuestion = array_diff($this->names($form), $knownQuestions) !== [];

            if ($hasNewQuestion || (! $isNamed && $form->name !== null)) {
                $source->fill($this->fields($platform, $form, $source));

                // A form first seen through a lead had no name yet.
                if (! $isNamed && $source->name === $this->name($platform, $form->id, null)) {
                    $source->name = $this->name($platform, $form->id, $form->name);
                }

                $source->save();
            }

            return $source;
        });
    }

    /**
     * The field map and the options with the form's new questions.
     *
     * @return array{field_map: array<string, string>|null, options: array<string, mixed>}
     */
    private function fields(AdLeadSource $platform, AdForm $form, ?LeadSource $source): array
    {
        $options = $source->options ?? [];
        $fieldMap = $source->field_map ?? [];
        $shown = is_array($options['fields'] ?? null) ? $options['fields'] : [];
        $known = is_array($options[self::OPTION] ?? null) ? $options[self::OPTION] : [];
        $questions = is_array($known['questions'] ?? null) ? array_values(array_filter($known['questions'], is_string(...))) : [];
        $taken = array_flip(array_map(FormFields::comparableName(...), [...$questions, ...array_map(strval(...), array_keys($fieldMap))]));

        foreach ($form->questions as $question) {
            $name = FormFields::name($question->name);
            $comparable = FormFields::comparableName($name);

            if ($comparable === '' || isset($taken[$comparable]) || count($fieldMap) >= LeadSourceRules::FIELDS_MAX) {
                continue;
            }

            $label = Str::limit(trim($question->label ?? ''), LeadSourceRules::LABEL_MAX, '');
            $taken[$comparable] = true;
            $questions[] = $name;
            // A contact detail takes one answer; a second email address goes to the message.
            $fieldMap[$name] = $question->target === null || in_array($question->target, $fieldMap, true) ? FieldTargets::MESSAGE : $question->target;
            $shown[] = ['name' => $name, 'label' => $label === '' ? null : $label, 'required' => false];
        }

        return [
            'field_map' => $fieldMap === [] ? null : $fieldMap,
            'options' => [
                ...$options,
                ...($shown === [] ? [] : ['fields' => $shown]),
                self::OPTION => array_filter([
                    'platform' => $platform->key(),
                    'id' => $form->id,
                    'name' => $form->name ?? $known['name'] ?? null,
                    'questions' => $questions,
                ], fn (mixed $value): bool => $value !== null),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function names(AdForm $form): array
    {
        return array_values(array_filter(
            array_map(fn ($question): string => FormFields::name($question->name), $form->questions),
            fn (string $name): bool => FormFields::comparableName($name) !== '',
        ));
    }

    private function name(AdLeadSource $platform, string $formId, ?string $formName): string
    {
        $formName = trim($formName ?? '');

        return Str::limit($platform->label().': '.($formName === '' ? __('form :id', ['id' => $formId]) : $formName), LeadSourceRules::NAME_MAX, '');
    }
}
