<?php

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Reporting\Database\Factories\AdSpendFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What was spent on the ads of a channel over some days (DES-0024 "Ad
 * spend", #62), on one campaign or on none in particular. Morph alias
 * `reporting.ad_spend`. In the install currency. Days are `Y-m-d` in the
 * install's timezone, and the amount is spread evenly over them.
 *
 * `import_key` is the row of the import that last wrote it.
 *
 * @property int $id
 * @property string $first_day
 * @property string $last_day
 * @property string $channel
 * @property string|null $campaign
 * @property string $campaign_key
 * @property Money $amount
 * @property string|null $note
 * @property string|null $import_key
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable(['first_day', 'last_day', 'channel', 'campaign', 'amount', 'note', 'import_key', 'created_by', 'updated_by'])]
#[UseFactory(AdSpendFactory::class)]
class AdSpend extends Model
{
    /** @use HasFactory<AdSpendFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'reporting.ad_spend';

    public const string VIEW_PERMISSION = 'reporting.ad_spend.view';

    public const string UPDATE_PERMISSION = 'reporting.ad_spend.update';

    private const int KEY_MAX = 255;

    /**
     * The form in which campaigns are compared: ` Spring Sale` and `spring
     * sale` are the same one. Empty for no campaign.
     */
    public static function campaignKey(?string $campaign): string
    {
        return mb_substr(mb_strtolower(trim((string) $campaign)), 0, self::KEY_MAX);
    }

    /**
     * Setting the campaign sets its key too, so they cannot differ.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function campaign(): Attribute
    {
        return Attribute::set(fn (?string $value): array => [
            'campaign' => trim((string) $value) === '' ? null : trim((string) $value),
            'campaign_key' => self::campaignKey($value),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => AsMoney::class,
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
