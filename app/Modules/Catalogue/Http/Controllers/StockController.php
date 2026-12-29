<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogue\Actions\ChangeStock;
use App\Modules\Catalogue\Http\Requests\StockRequest;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Changes the quantity on hand from the item page (DES-0027, TASK-0270).
 */
class StockController extends Controller
{
    public function store(StockRequest $request, CatalogueItem $item, ChangeStock $changeStock): RedirectResponse
    {
        $changeStock->handle(
            $this->actor($request),
            $item,
            $request->kind(),
            (string) $request->text('quantity'),
            $request->text('note'),
            setsLowAt: $request->has('low_at'),
            lowAt: $request->text('low_at'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Stock of :item saved.', ['item' => $item->name])]);

        return to_route('catalogue.items.show', $item);
    }

    public function stop(Request $request, CatalogueItem $item, ChangeStock $changeStock): RedirectResponse
    {
        $changeStock->stop($this->actor($request), $item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The stock of :item is no longer counted.', ['item' => $item->name])]);

        return to_route('catalogue.items.show', $item);
    }

    private function actor(Request $request): User
    {
        Gate::authorize(CatalogueItem::VIEW_PERMISSION);
        Gate::authorize(CatalogueItem::UPDATE_STOCK_PERMISSION);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
