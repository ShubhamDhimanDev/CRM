<?php

namespace App\Modules\Pipelines\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Actions\MarkDealLost;
use App\Modules\Pipelines\Actions\MarkDealWon;
use App\Modules\Pipelines\Actions\ReopenDeal;
use App\Modules\Pipelines\Actions\SaveMoveFields;
use App\Modules\Pipelines\Http\Requests\CloseDealRequest;
use App\Modules\Pipelines\Http\Requests\ReopenDealRequest;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Platform\Contracts\RecordVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Closes deals as won or lost and reopens lost ones (DES-0007 "Deal
 * lifecycle"), from the dialogs on the board and the deal page (TASK-0074).
 * Fields sent along are saved in the same transaction, so a refused change
 * saves nothing.
 */
class DealCloseController extends Controller
{
    public function __construct(private readonly SaveMoveFields $saveMoveFields) {}

    /**
     * The active reasons for the lost dialog, for anyone who may close deals.
     */
    public function reasons(Request $request, RecordVisibility $visibility): JsonResponse
    {
        abort_unless($visibility->permits($this->actor($request), 'pipelines.deal.update'), 403);

        return response()->json([
            'reasons' => LostReason::query()->whereNull('archived_at')->orderBy('position')->orderBy('id')->get()->map(fn (LostReason $reason): array => [
                'id' => $reason->id,
                'label' => $reason->label,
                'requiresNote' => $reason->requires_note,
            ])->values()->all(),
        ]);
    }

    public function won(CloseDealRequest $request, Deal $deal, MarkDealWon $markDealWon): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $deal);

        $deal = DB::transaction(function () use ($request, $user, $deal, $markDealWon): Deal {
            $deal = $this->saveMoveFields->handle($user, $deal, null, $request->customFieldValues());

            return $markDealWon->handle($user, $deal, $request->string('value')->toString());
        });

        return $this->done(__(':deal is won.', ['deal' => $deal->title]));
    }

    public function lost(CloseDealRequest $request, Deal $deal, MarkDealLost $markDealLost): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $deal);

        $deal = DB::transaction(function () use ($request, $user, $deal, $markDealLost): Deal {
            $deal = $this->saveMoveFields->handle($user, $deal, $request->value(), $request->customFieldValues());

            return $markDealLost->handle($user, $deal, $request->integer('lost_reason_id'), $request->note());
        });

        return $this->done(__(':deal is lost.', ['deal' => $deal->title]));
    }

    public function reopen(ReopenDealRequest $request, Deal $deal, ReopenDeal $reopenDeal): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('reopen', $deal);

        $deal = $reopenDeal->handle($user, $deal, $request->integer('stage_id'));

        return $this->done(__(':deal is open again.', ['deal' => $deal->title]));
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
