<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\LeadAttributionFactory;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a deal first arrived (DES-0007 "Leads", #5, #6, #9): source, channel
 * key (K10), UTM values, click ids, ad campaign details and the service area
 * check. One row per deal, written by `CaptureLead`. `is_incomplete` marks a
 * lead from a form the visitor did not finish, until they send one.
 *
 * @property int $id
 * @property int $deal_id
 * @property int $source_id
 * @property string $channel
 * @property string|null $utm_source
 * @property string|null $utm_medium
 * @property string|null $utm_campaign
 * @property string|null $utm_term
 * @property string|null $utm_content
 * @property string|null $referrer
 * @property string|null $landing_page
 * @property array<string, string>|null $click_ids
 * @property string|null $campaign_id
 * @property string|null $adset_id
 * @property string|null $ad_id
 * @property string|null $form_external_id
 * @property string|null $campaign_name
 * @property string|null $adset_name
 * @property string|null $ad_name
 * @property string|null $form_name
 * @property string|null $postcode
 * @property string|null $locality
 * @property int|null $service_area_id
 * @property bool $out_of_area
 * @property bool $is_incomplete
 * @property CarbonImmutable|null $escalated_at
 * @property CarbonImmutable $captured_at
 * @property-read Deal $deal
 * @property-read LeadSource $source
 * @property-read ServiceArea|null $serviceArea
 */
#[Fillable(['deal_id', 'source_id', 'channel', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'referrer', 'landing_page', 'click_ids', 'campaign_id', 'adset_id', 'ad_id', 'form_external_id', 'campaign_name', 'adset_name', 'ad_name', 'form_name', 'postcode', 'locality', 'service_area_id', 'out_of_area', 'is_incomplete', 'escalated_at', 'captured_at'])]
#[UseFactory(LeadAttributionFactory::class)]
class LeadAttribution extends Model
{
    /** @use HasFactory<LeadAttributionFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_incomplete' => false];

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /**
     * @return BelongsTo<LeadSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class);
    }

    /**
     * @return BelongsTo<ServiceArea, $this>
     */
    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'source_id' => 'integer',
            'click_ids' => 'array',
            'service_area_id' => 'integer',
            'out_of_area' => 'boolean',
            'is_incomplete' => 'boolean',
            'escalated_at' => 'immutable_datetime',
            'captured_at' => 'immutable_datetime',
        ];
    }
}
