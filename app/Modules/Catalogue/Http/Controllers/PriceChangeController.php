<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogue\Actions\ApplyPriceChange;
use App\Modules\Catalogue\Actions\PreviewPriceChange;
use App\Modules\Catalogue\Http\Requests\PriceChangeRequest;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Bulk price changes of the catalogue list (DES-0009 "Catalogue", #38): the
 * preview, the start, and going on after a stop. The list page shows the
 * latest change; the dialog is TASK-0096.
 */
class PriceChangeController extends Controller
{
    public function preview(PriceChangeRequest $request, PreviewPriceChange $previewPriceChange): JsonResponse
    {
        return response()->json($previewPriceChange->handle($this->actor($request), ...$request->change()));
    }

    public function store(PriceChangeRequest $request, ApplyPriceChange $applyPriceChange): RedirectResponse
    {
        $change = $applyPriceChange->handle($this->actor($request), ...$request->change(), previousChangeId: $request->previousChangeId());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('The price of :count item is being changed.|The prices of :count items are being changed.', $change->total_count, ['count' => $change->total_count])]);

        return back();
    }

    public function resume(Request $request, CataloguePriceChange $priceChange, ApplyPriceChange $applyPriceChange): RedirectResponse
    {
        $this->actor($request);
        $applyPriceChange->resume($priceChange);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The price change goes on where it stopped.')]);

        return back();
    }

    private function actor(Request $request): User
    {
        Gate::authorize(CatalogueItem::UPDATE_PERMISSION);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
