<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Visibility;

use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\HasVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A test-only scoped record on a test-only table, with the default owner
 * and team columns plus an `assigned_to_id` owner column.
 *
 * @property int $id
 * @property int|null $owner_id
 * @property int|null $assigned_to_id
 * @property int|null $team_id
 */
class VisibleRecord extends Model implements HasVisibility
{
    use AppliesVisibility;

    protected $table = 'visible_records';

    protected $guarded = [];

    public static function createTable(): void
    {
        Schema::create('visible_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable();
            $table->foreignId('assigned_to_id')->nullable();
            $table->foreignId('team_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * @return list<string>
     */
    public function visibilityOwnerColumns(): array
    {
        return ['owner_id', 'assigned_to_id'];
    }
}
