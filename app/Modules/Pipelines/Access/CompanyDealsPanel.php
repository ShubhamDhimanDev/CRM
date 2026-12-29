<?php

namespace App\Modules\Pipelines\Access;

use App\Models\User;
use App\Modules\Contacts\Data\CompanyPanel;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Platform\Contracts\Settings;

/**
 * The deals of everybody in a company that the user can see, on the company
 * page (DES-0026): open ones first, newest first, with their assets.
 */
class CompanyDealsPanel
{
    public const int LIMIT = 20;

    public function __construct(private readonly Settings $settings) {}

    public function panel(): CompanyPanel
    {
        return new CompanyPanel(
            key: 'pipelines.deals',
            label: __('Deals'),
            module: PipelinesModule::key(),
            component: 'pipelines/company-deals',
            props: $this->props(...),
            order: 20,
            permission: Deal::VIEW_PERMISSION,
        );
    }

    /**
     * @return array{deals: list<array{id: int, title: string, status: string, stage: string, value: string|null, owner: string|null, contact: string, assets: string|null}>, total: int, labels: array{singular: string, plural: string}}
     */
    public function props(Company $company, User $user): array
    {
        $query = Deal::query()
            ->visibleTo($user, Deal::VIEW_PERMISSION)
            ->whereIn('contact_id', Contact::query()->where('company_id', $company->id)->select('id'));
        $labels = $this->settings->get(PipelineLabelsSettings::class);

        return [
            'total' => (clone $query)->count(),
            'deals' => array_values($query
                ->with(['stage:id,name', 'owner:id,name', 'contact:id,display_name', 'assets:id,identifier'])
                ->orderByRaw("case when status = 'open' then 0 else 1 end")
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::LIMIT)
                ->get()
                ->map(fn (Deal $deal): array => [
                    'id' => $deal->id,
                    'title' => $deal->title,
                    'status' => $deal->status->value,
                    'stage' => $deal->stage->name,
                    'value' => $deal->value?->storageValue(),
                    'owner' => $deal->owner?->name,
                    'contact' => $deal->contact->display_name,
                    'assets' => $deal->assets->isEmpty() ? null : $deal->assets->map(fn (CompanyAsset $asset): string => $asset->identifier)->implode(', '),
                ])->all()),
            'labels' => ['singular' => $labels->singular, 'plural' => $labels->plural],
        ];
    }
}
