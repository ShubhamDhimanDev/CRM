<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Says which assets of the customer's company, such as vehicles, a deal is
 * about (DES-0026). Only those of the company its contact works for that are
 * in use can be added; one the deal already has may stay. Audited as
 * `pipelines.deal.assets_changed`. The caller authorises `update` on the deal.
 */
class SetDealAssets
{
    public const string AUDIT_EVENT = Deal::ALIAS.'.assets_changed';

    public function __construct(
        private readonly EnsureContactNotErased $ensureNotErased,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  list<int>  $assetIds  Every asset the deal should have
     *
     * @throws ValidationException keyed `asset_ids` or `deal`
     */
    public function handle(?User $actor, Deal $deal, array $assetIds): Deal
    {
        return DB::transaction(function () use ($actor, $deal, $assetIds): Deal {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            $this->ensureNotErased->handle($deal->contact_id, 'deal');

            $before = $deal->assets()->get();
            $added = array_values(array_diff(array_unique($assetIds), $before->modelKeys()));
            $companyId = Company::ofContact($deal->contact_id)?->id;

            $allowed = $added === [] || $companyId === null ? 0 : CompanyAsset::query()
                ->whereKey($added)
                ->where('company_id', $companyId)
                ->whereNull('archived_at')
                ->count();

            if ($allowed !== count($added)) {
                throw ValidationException::withMessages(['asset_ids' => __('Choose from what the company of this contact has in use.')]);
            }

            $changes = $deal->assets()->sync($assetIds);

            if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                $this->recordAudit->handle(new AuditEntry(
                    event: self::AUDIT_EVENT,
                    subject: $deal,
                    before: ['assets' => $before->pluck('identifier')->all()],
                    after: ['assets' => $deal->assets()->pluck('identifier')->all()],
                    actorId: $actor?->id,
                ));
            }

            return $deal;
        });
    }
}
