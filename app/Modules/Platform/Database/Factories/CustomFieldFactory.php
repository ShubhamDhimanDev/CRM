<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Models\CustomField;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Custom field definitions for tests and local seeding. Real definitions are
 * written by the custom field Actions (`CreateCustomField`, ...), which
 * validate and audit them; a factory row is neither.
 *
 * @extends Factory<CustomField>
 */
class CustomFieldFactory extends Factory
{
    /**
     * @var class-string<CustomField>
     */
    protected $model = CustomField::class;

    /**
     * Define the model's default state: an optional text field seeded by a pack.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity' => 'testing.record',
            'key' => 'field_'.fake()->unique()->numberBetween(1, 999999),
            'label' => ucfirst(fake()->word()).' '.fake()->word(),
            'type' => 'text',
            'config' => null,
            'options' => null,
            'is_required' => false,
            'help_text' => null,
            'group' => null,
            'position' => 0,
            'show_on_documents' => false,
            'archived_at' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    /**
     * A field of the given record type.
     */
    public function forEntity(string $entity): static
    {
        return $this->state(fn (): array => ['entity' => $entity]);
    }

    /**
     * A text field of at most the given length.
     */
    public function text(?int $maxLength = null): static
    {
        return $this->state(fn (): array => [
            'type' => 'text',
            'config' => $maxLength === null ? null : ['max_length' => $maxLength],
        ]);
    }

    /**
     * A number field with the given settings.
     */
    public function number(?int $decimals = null, int|float|null $min = null, int|float|null $max = null): static
    {
        $config = array_filter(['decimals' => $decimals, 'min' => $min, 'max' => $max], fn (mixed $value): bool => $value !== null);

        return $this->state(fn (): array => [
            'type' => 'number',
            'config' => $config === [] ? null : $config,
        ]);
    }

    /**
     * A date field between the given bounds (`Y-m-d` or `today ...`).
     */
    public function date(?string $min = null, ?string $max = null): static
    {
        $config = array_filter(['min' => $min, 'max' => $max], fn (?string $value): bool => $value !== null);

        return $this->state(fn (): array => [
            'type' => 'date',
            'config' => $config === [] ? null : $config,
        ]);
    }

    /**
     * A select field with the given option values (labels from the values);
     * values listed in `$archived` are archived options.
     *
     * @param  list<string>  $values
     * @param  list<string>  $archived
     */
    public function select(array $values = ['small', 'medium', 'large'], array $archived = []): static
    {
        return $this->state(fn (): array => [
            'type' => 'select',
            'options' => self::options($values, $archived),
        ]);
    }

    /**
     * A multi-select field with the given option values.
     *
     * @param  list<string>  $values
     * @param  list<string>  $archived
     */
    public function multiSelect(array $values = ['red', 'green', 'blue'], array $archived = [], ?int $maxSelections = null): static
    {
        return $this->state(fn (): array => [
            'type' => 'multi_select',
            'options' => self::options($values, $archived),
            'config' => $maxSelections === null ? null : ['max_selections' => $maxSelections],
        ]);
    }

    /**
     * A yes/no field.
     */
    public function boolean(): static
    {
        return $this->state(fn (): array => ['type' => 'boolean']);
    }

    /**
     * A field every record must fill.
     */
    public function required(): static
    {
        return $this->state(fn (): array => ['is_required' => true]);
    }

    /**
     * A field shown on quotes and invoices.
     */
    public function onDocuments(): static
    {
        return $this->state(fn (): array => ['show_on_documents' => true]);
    }

    /**
     * An archived field: hidden from forms, values kept.
     */
    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => CarbonImmutable::now()]);
    }

    /**
     * Created from the admin panel by a user.
     */
    public function createdBy(?User $user = null): static
    {
        return $this->state(function () use ($user): array {
            $userId = ($user ?? User::factory()->create())->id;

            return ['created_by' => $userId, 'updated_by' => $userId];
        });
    }

    /**
     * @param  list<string>  $values
     * @param  list<string>  $archived
     * @return list<array{value: string, label: string, colour: null, archived: bool}>
     */
    private static function options(array $values, array $archived): array
    {
        return array_map(fn (string $value): array => [
            'value' => $value,
            'label' => ucfirst(str_replace(['_', '-'], ' ', $value)),
            'colour' => null,
            'archived' => in_array($value, $archived, true),
        ], $values);
    }
}
