<?php

namespace App\Modules\Leads\Queries;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What an assignment rule can choose from (DES-0007 "Assignment"), by name.
 * Archived records and deactivated users come along marked as gone, because
 * a rule or default may still name them.
 */
class AssignmentChoices
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array{people: list<array{value: string, label: string, isGone: bool}>, teams: list<array{value: string, label: string, isGone: bool}>, pipelines: list<array{value: string, label: string, isGone: bool}>, sources: list<array{value: string, label: string, isGone: bool}>, serviceAreas: list<array{value: string, label: string, isGone: bool}>, channels: list<array{value: string, label: string, isGone: bool}>}
     */
    public function handle(): array
    {
        return [
            'people' => $this->options(User::query(), 'deactivated_at'),
            'teams' => $this->options(Team::query(), 'archived_at'),
            'pipelines' => $this->options(Pipeline::query(), 'archived_at'),
            'sources' => $this->options(LeadSource::query(), 'archived_at'),
            'serviceAreas' => $this->options(ServiceArea::query(), 'archived_at'),
            'channels' => array_map(
                fn (array $channel): array => ['value' => $channel['key'], 'label' => $channel['label'], 'isGone' => false],
                $this->settings->get(LeadChannelsSettings::class)->channels,
            ),
        ];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return list<array{value: string, label: string, isGone: bool}>
     */
    private function options(Builder $query, string $goneColumn): array
    {
        $options = [];

        foreach ($query->toBase()->orderBy('name')->orderBy('id')->get(['id', 'name', $goneColumn.' as gone_at']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name, 'isGone' => $row->gone_at !== null];
        }

        return $options;
    }
}
