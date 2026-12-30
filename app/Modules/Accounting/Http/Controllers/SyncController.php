<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\AlertSyncProblems;
use App\Modules\Accounting\Jobs\SendToAccounting;
use App\Modules\Accounting\Queries\AccountingState;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Starts the sync by hand, with everything that had a problem.
 */
class SyncController extends Controller
{
    public function __invoke(AccountingState $state): RedirectResponse
    {
        Gate::authorize(AlertSyncProblems::PERMISSION);

        if ($state->activeSystem() === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The sync is off or not connected.')]);

            return back();
        }

        SendToAccounting::dispatch(CarbonImmutable::now());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('The sync is running. Look again in a minute.')]);

        return back();
    }
}
