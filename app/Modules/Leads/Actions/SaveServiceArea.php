<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Leads\Models\ServiceAreaLocation;
use App\Modules\Pipelines\Actions\PipelineKeys;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes a service area with everything it covers (DES-0007
 * "Leads", #6). Ranges of postcodes become rows; the places are replaced as
 * a set. Deals keep the area they have. The area is audited through
 * `RecordsAudit` and its places as `leads.service_area.locations_changed`.
 * The caller authorises `leads.service_area.update`.
 */
class SaveServiceArea
{
    private const int CHUNK = 500;

    public function __construct(
        private readonly PipelineKeys $keys,
        private readonly ServiceAreaRules $rules,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  ServiceArea|null  $area  Null adds one
     * @param  list<string>  $postcodes  Postcodes and ranges such as "2000-2234"
     * @param  list<string>  $localities
     *
     * @throws ValidationException keyed `name`, `postcodes` or `localities`
     */
    public function handle(?User $actor, ?ServiceArea $area, string $name, array $postcodes, array $localities): ServiceArea
    {
        $name = $this->rules->name($name);
        $postcodes = $this->rules->postcodes($postcodes);
        $localities = $this->rules->localities($localities);

        return DB::transaction(function () use ($actor, $area, $name, $postcodes, $localities): ServiceArea {
            $area = $area === null
                ? new ServiceArea(['key' => $this->keys->keyFor(null, $name, fn (string $candidate): bool => ServiceArea::query()->where('key', $candidate)->exists(), 'area')])
                : ServiceArea::query()->lockForUpdate()->findOrFail($area->id);
            $area->name = $name;
            $area->save();

            $before = [
                'postcodes' => $this->replace($area, 'postcode', $postcodes),
                'localities' => $this->replace($area, 'locality_normalized', $localities),
            ];

            if ($before['postcodes'] !== $postcodes || $before['localities'] !== $localities) {
                $this->recordAudit->handle(new AuditEntry(
                    event: ServiceArea::ALIAS.'.locations_changed',
                    subject: $area,
                    before: ['postcodes' => ServiceAreaRules::asRanges($before['postcodes']), 'localities' => $before['localities']],
                    after: ['postcodes' => ServiceAreaRules::asRanges($postcodes), 'localities' => $localities],
                    actorId: $actor?->id,
                ));
            }

            return $area;
        });
    }

    /**
     * Makes the area's rows of one kind match the values.
     *
     * @param  'postcode'|'locality_normalized'  $column
     * @param  list<string>  $values
     * @return list<string> The values before
     */
    private function replace(ServiceArea $area, string $column, array $values): array
    {
        $before = [];

        foreach ($area->locations()->whereNotNull($column)->pluck($column) as $value) {
            $before[] = (string) $value;
        }

        sort($before, SORT_STRING);

        foreach (array_chunk(array_values(array_diff($before, $values)), self::CHUNK) as $removed) {
            $area->locations()->whereIn($column, $removed)->delete();
        }

        foreach (array_chunk(array_values(array_diff($values, $before)), self::CHUNK) as $added) {
            ServiceAreaLocation::query()->insert(array_map(fn (string $value): array => ['service_area_id' => $area->id, $column => $value], $added));
        }

        return $before;
    }
}
