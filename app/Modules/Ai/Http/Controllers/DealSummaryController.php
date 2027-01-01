<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ai\Actions\SummariseDeal;
use App\Modules\Ai\Contracts\TextModelFailed;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Writes the summary of a deal while the user waits (DES-0045).
 */
class DealSummaryController extends Controller
{
    public function __invoke(Request $request, Deal $deal, SummariseDeal $summariseDeal): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('view', $deal);

        try {
            $summariseDeal->handle($user, $deal);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('The summary is ready.')]);
        } catch (TextModelFailed $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);
        }

        return back();
    }
}
