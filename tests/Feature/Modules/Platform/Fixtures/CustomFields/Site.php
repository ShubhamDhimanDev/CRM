<?php

namespace Tests\Feature\Modules\Platform\Fixtures\CustomFields;

use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use Illuminate\Database\Eloquent\Model;

/**
 * A second record type with custom fields (`testing.site`), hard-deleting,
 * whose ids overlap the service jobs' ids.
 *
 * @property int $id
 * @property string $name
 */
class Site extends Model
{
    use HasCustomFields;

    public const string ALIAS = 'testing.site';

    protected $table = 'testing_sites';

    protected $guarded = [];
}
