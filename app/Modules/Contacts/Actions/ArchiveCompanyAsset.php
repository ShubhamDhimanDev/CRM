<?php

namespace App\Modules\Contacts\Actions;

use App\Modules\Contacts\Models\CompanyAsset;
use Illuminate\Support\Facades\DB;

/**
 * Takes something a company owned out of use, or back into use (DES-0026).
 * Deals that have it keep it. The caller authorises `update` on the company.
 */
class ArchiveCompanyAsset
{
    public function handle(CompanyAsset $asset, bool $isArchived): CompanyAsset
    {
        return DB::transaction(function () use ($asset, $isArchived): CompanyAsset {
            $asset = CompanyAsset::query()->lockForUpdate()->findOrFail($asset->id);

            if (($asset->archived_at !== null) !== $isArchived) {
                $asset->archived_at = $isArchived ? now()->toImmutable() : null;
                $asset->save();
            }

            return $asset;
        });
    }
}
