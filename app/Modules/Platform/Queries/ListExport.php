<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Csv;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListSchema;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\ListFieldType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A list as CSV (DES-0007 "Exporters", A1): the columns, filters, search and
 * order of the list, and only the records the user may both view and export.
 *
 * Dates with a time are written as `2026-12-23 14:05` in the install's
 * timezone and numbers without separators, so every spreadsheet reads them
 * the same way. The file starts with a byte order mark, without which Excel
 * misreads accents. A text a spreadsheet would run as a formula gets an
 * apostrophe in front.
 */
class ListExport
{
    /**
     * Records read at a time.
     */
    private const int CHUNK = 500;

    public function __construct(
        private readonly ListRegistry $lists,
        private readonly ListQuery $listQuery,
        private readonly RecordVisibility $visibility,
        private readonly RecordTypeRegistry $recordTypes,
        private readonly Settings $settings,
    ) {}

    /**
     * Whether the user may open the list and export it, at any scope.
     */
    public function isAllowed(User $user, string $listKey): bool
    {
        return $this->lists->canView($user, $listKey)
            && ($permission = $this->lists->definition($listKey)->exportPermission) !== null
            && $this->visibility->permits($user, $permission);
    }

    public function count(ListSchema $schema, ListState $state, User $user): int
    {
        return $this->query($schema, $state, $user)->toBase()->getCountForPagination();
    }

    /**
     * Writes the header and every row to the stream.
     *
     * @param  resource  $stream
     * @return int The number of rows, without the header
     */
    public function write($stream, ListSchema $schema, ListState $state, User $user): int
    {
        $columns = array_map(fn (string $key): ListColumn => $schema->columns[$key], $state->columns);
        $timezone = $this->settings->get(RegionalSettings::class)->timezone;

        if (fwrite($stream, Csv::BYTE_ORDER_MARK) === false) {
            throw new RuntimeException('The export file cannot be written.');
        }

        Csv::put($stream, array_map(fn (ListColumn $column): string => Csv::escaped($column->label), $columns));

        $query = $this->query($schema, $state, $user);
        $cursor = null;
        $count = 0;

        do {
            $page = (clone $query)->cursorPaginate(self::CHUNK, cursor: $cursor);

            foreach ($page->items() as $record) {
                Csv::put($stream, array_map(fn (ListColumn $column): string => $this->text($column, ($column->value)($record), $timezone), $columns));
                $count++;
            }

            $cursor = $page->nextCursor();
        } while ($cursor !== null);

        return $count;
    }

    /**
     * What the list holds, in the plural, such as "Deals".
     */
    public function label(string $listKey): string
    {
        $alias = (new ($this->lists->definition($listKey)->model))->getMorphClass();

        return __($this->recordTypes->get($alias)->pluralLabel ?? Str::headline(Str::after($listKey, '.')));
    }

    /**
     * Such as `deals-2026-12-23.csv`.
     */
    public function fileName(string $listKey, ?CarbonImmutable $moment = null): string
    {
        $day = ($moment ?? CarbonImmutable::now())->setTimezone($this->settings->get(RegionalSettings::class)->timezone);

        return Str::slug(Str::after($listKey, '.')).'-'.$day->format('Y-m-d').'.csv';
    }

    /**
     * @return Builder<Model>
     */
    private function query(ListSchema $schema, ListState $state, User $user): Builder
    {
        $definition = $schema->definition;
        $query = $this->listQuery->query($schema, $state, $user);

        if ($definition->exportPermission === null) {
            return $query->whereRaw('1 = 0');
        }

        // The view may reach further than the export, so both apply.
        if (is_subclass_of($definition->model, HasVisibility::class)) {
            return $query->scopes(['visibleTo' => [$user, $definition->exportPermission]]);
        }

        return $user->can($definition->exportPermission) ? $query : $query->whereRaw('1 = 0');
    }

    private function text(ListColumn $column, mixed $value, string $timezone): string
    {
        if (is_array($value)) {
            $labels = array_map(fn (mixed $item): string => is_array($item) && is_scalar($item['label'] ?? null) ? (string) $item['label'] : '', $value);

            return Csv::escaped(implode(', ', array_filter($labels, fn (string $label): bool => $label !== '')));
        }

        if (is_bool($value)) {
            return $value ? __('Yes') : __('No');
        }

        if (! is_scalar($value)) {
            return '';
        }

        $text = (string) $value;

        // A plain number is no formula, also when it is negative.
        if ($column->type === ListFieldType::Number && is_numeric($text)) {
            return $text;
        }

        if ($column->type === ListFieldType::Money && is_numeric($text)) {
            $amount = Money::of($text);
            $minorUnits = Currency::install()->minorUnits();

            // A unit price can have more decimals than the currency has.
            return $amount->equals($amount->rounded(Currency::install()))
                ? $amount->toDecimalString($minorUnits)
                : rtrim($amount->storageValue(), '0');
        }

        if ($column->type === ListFieldType::Date && str_contains($text, 'T')) {
            return CarbonImmutable::parse($text)->setTimezone($timezone)->format('Y-m-d H:i');
        }

        return Csv::escaped($text);
    }
}
