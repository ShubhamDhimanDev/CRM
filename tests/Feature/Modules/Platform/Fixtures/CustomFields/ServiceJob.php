<?php

namespace Tests\Feature\Modules\Platform\Fixtures\CustomFields;

use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\HasTags;
use App\Modules\Platform\Contracts\HasVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A soft-deleting, scoped record type with custom fields and tags (`testing.service_job`),
 * on a test-only table created by `CustomFieldFixtures::setUp()`.
 *
 * @property int $id
 * @property string $name
 * @property int|null $owner_id
 * @property int|null $team_id
 */
class ServiceJob extends Model implements HasVisibility
{
    use AppliesVisibility, HasCustomFields, HasTags, SoftDeletes;

    public const string ALIAS = 'testing.service_job';

    protected $table = 'testing_service_jobs';

    protected $guarded = [];
}
