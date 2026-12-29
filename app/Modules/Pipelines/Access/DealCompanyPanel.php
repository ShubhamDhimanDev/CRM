<?php

namespace App\Modules\Pipelines\Access;

use App\Models\User;
use App\Modules\Contacts\Data\Settings\CompanyAssetSettings;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Pipelines\Data\DealPanel;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Platform\Contracts\Settings;

/**
 * The company of the deal's contact on the deal page, whether it is on hold,
 * and which of its assets, such as vehicles, the deal is about (DES-0026).
 */
class DealCompanyPanel
{
    public function __construct(private readonly Settings $settings) {}

    public function panel(): DealPanel
    {
        return new DealPanel(
            key: 'pipelines.deal_company',
            label: __('Company'),
            module: PipelinesModule::key(),
            component: 'pipelines/deal-company',
            props: $this->props(...),
            order: 1,
        );
    }

    /**
     * Whoever sees the deal sees the name of the company, as with the contact.
     *
     * @return array{dealId: int, company: array{id: int, name: string, isOnHold: bool, holdReason: string|null, canView: bool}|null, assetLabels: array{singular: string, plural: string, identifier: string}, assets: list<array{id: int, identifier: string, name: string|null}>, choices: list<array{id: int, identifier: string, name: string|null}>, canUpdate: bool}|null
     */
    public function props(Deal $deal, User $user): ?array
    {
        $company = Company::ofContact($deal->contact_id);
        $chosen = $deal->assets()->get();

        if ($company === null && $chosen->isEmpty()) {
            return null;
        }

        $row = fn (CompanyAsset $asset): array => ['id' => $asset->id, 'identifier' => $asset->identifier, 'name' => $asset->name];
        $canUpdate = $user->can('update', $deal);
        $choices = $canUpdate && $company !== null
            ? $company->assets()->whereNull('archived_at')->whereNotIn('id', $chosen->modelKeys())->orderBy('identifier')->get()
            : collect();

        return [
            'dealId' => $deal->id,
            'company' => $company === null ? null : [
                'id' => $company->id,
                'name' => $company->name,
                'isOnHold' => $company->is_on_hold,
                'holdReason' => $company->hold_reason,
                'canView' => $user->can('view', $company),
            ],
            'assetLabels' => $this->settings->get(CompanyAssetSettings::class)->toArray(),
            'assets' => array_values($chosen->map($row)->all()),
            'choices' => array_values($choices->map($row)->all()),
            'canUpdate' => $canUpdate,
        ];
    }
}
