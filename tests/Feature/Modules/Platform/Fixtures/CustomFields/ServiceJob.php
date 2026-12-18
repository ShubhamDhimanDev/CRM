<?php

namespace Tests\Feature\Modules\Platform\Fixtures\CustomFields;

use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A soft-deleting record type with custom fields (`testing.service_job`),
 * on a test-only table created by `CustomFieldFixtures::setUp()`.
 *
 * @property int $id
 * @property string $name
 */
class ServiceJob extends Model
{
    use HasCustomFields, SoftDeletes;

    public const string ALIAS = 'testing.service_job';

    protected $table = 'testing_service_jobs';

    protected $guarded = [];
}
