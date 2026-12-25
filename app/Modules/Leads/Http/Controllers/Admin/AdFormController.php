<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Leads\Actions\SyncAdForms;
use App\Modules\Leads\Contracts\AdPlatformFailed;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Takes over the lead forms of the connected ad platforms as lead sources.
 * The route requires `leads.source.update`.
 */
class AdFormController extends Controller
{
    public function store(SyncAdForms $syncAdForms): RedirectResponse
    {
        try {
            $new = $syncAdForms->handle();
            $toast = ['type' => 'success', 'message' => $new === 0
                ? __('There are no new forms.')
                : trans_choice(':count new form. Check its fields and switch it on.|:count new forms. Check their fields and switch them on.', $new)];
        } catch (AdPlatformFailed $exception) {
            $toast = ['type' => 'error', 'message' => $exception->getMessage()];
        }

        Inertia::flash('toast', $toast);

        return to_route('leads.sources.index');
    }
}
