<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Actions\ArchiveCompanyAsset;
use App\Modules\Contacts\Actions\SaveCompanyAsset;
use App\Modules\Contacts\Http\Requests\CompanyAssetRequest;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * What a company owns, such as vehicles (DES-0026). Whoever may change the
 * company may change them.
 */
class CompanyAssetController extends Controller
{
    public function store(CompanyAssetRequest $request, Company $company, SaveCompanyAsset $saveAsset): RedirectResponse
    {
        Gate::authorize('update', $company);
        $asset = $this->save($request, $saveAsset, $company, null);

        return $this->done($company, __(':asset added.', ['asset' => $asset->identifier]));
    }

    public function update(CompanyAssetRequest $request, Company $company, CompanyAsset $asset, SaveCompanyAsset $saveAsset): RedirectResponse
    {
        Gate::authorize('update', $company);
        $asset = $this->save($request, $saveAsset, $company, $asset);

        return $this->done($company, __(':asset saved.', ['asset' => $asset->identifier]));
    }

    public function archive(Company $company, CompanyAsset $asset, ArchiveCompanyAsset $archiveAsset): RedirectResponse
    {
        Gate::authorize('update', $company);
        $archiveAsset->handle($asset, true);

        return $this->done($company, __(':asset is out of use.', ['asset' => $asset->identifier]));
    }

    public function unarchive(Company $company, CompanyAsset $asset, ArchiveCompanyAsset $archiveAsset): RedirectResponse
    {
        Gate::authorize('update', $company);
        $archiveAsset->handle($asset, false);

        return $this->done($company, __(':asset is in use again.', ['asset' => $asset->identifier]));
    }

    private function save(CompanyAssetRequest $request, SaveCompanyAsset $saveAsset, Company $company, ?CompanyAsset $asset): CompanyAsset
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return DB::transaction(function () use ($request, $user, $saveAsset, $company, $asset): CompanyAsset {
            $asset = $saveAsset->handle($user, $company, $asset, $request->text('identifier') ?? '', $request->text('name'), $request->text('notes'));

            if (($values = $request->customFieldValues()) !== null) {
                $asset->saveCustomFields($values, $user);
            }

            return $asset;
        });
    }

    private function done(Company $company, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('companies.show', $company);
    }
}
