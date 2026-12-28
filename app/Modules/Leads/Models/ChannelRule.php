<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\ChannelRuleFactory;
use App\Modules\Platform\Contracts\Concerns\ComparesJsonContent;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A rule that derives a lead's channel (DES-0007 K10). Morph alias
 * `leads.channel_rule`. Active rules are tried by `position`; the first
 * match sets `channel`, a key from the `leads.channels` setting.
 *
 * `conditions` are read by `ChannelConditions`: click id present,
 * `utm_medium` in, `utm_source` in, referrer domain in, source type in, with
 * or without a referrer or UTM values. All that are set must hold.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $position
 * @property array<string, mixed> $conditions
 * @property string $channel
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'name', 'position', 'conditions', 'channel', 'is_active'])]
#[UseFactory(ChannelRuleFactory::class)]
class ChannelRule extends Model
{
    /** @use HasFactory<ChannelRuleFactory> */
    use ComparesJsonContent, HasFactory, RecordsAudit;

    public const string ALIAS = 'leads.channel_rule';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'conditions' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
