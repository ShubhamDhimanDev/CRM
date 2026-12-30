<?php

namespace App\Modules\Activities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activities\Actions\StartPhoneCall;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Calls the customer of a deal or contact from the CRM (DES-0034, #12).
 */
class PhoneCallController extends Controller
{
    public function store(Request $request, string $target, int $id, TimelineTargetRegistry $targets, StartPhoneCall $startPhoneCall): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        [$timelineTarget, $record] = $targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $startPhoneCall->handle($user, $timelineTarget, $record);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your phone rings now. Pick up to be connected.')]);

        return back();
    }
}
