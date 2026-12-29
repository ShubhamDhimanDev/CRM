<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogue\Actions\SavePromotion;
use App\Modules\Catalogue\Http\Requests\PromotionRequest;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Catalogue\Queries\ItemDetails;
use App\Modules\Catalogue\Queries\PromotionDetails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The promotions and their form (DES-0027, TASK-0271). Whoever sees the
 * catalogue sees them.
 */
class PromotionController extends Controller
{
    public function index(Request $request, PromotionDetails $promotions, ItemDetails $items): Response
    {
        Gate::authorize(CatalogueItem::VIEW_PERMISSION);

        return Inertia::render('catalogue/promotions', [
            'promotions' => $promotions->all(),
            'choices' => $promotions->choices(),
            'tax' => $items->tax(),
            'can' => ['update' => $request->user()?->can(Promotion::UPDATE_PERMISSION) === true],
        ]);
    }

    public function store(PromotionRequest $request, SavePromotion $savePromotion): RedirectResponse
    {
        return $this->save($request, $savePromotion, null);
    }

    public function update(PromotionRequest $request, Promotion $promotion, SavePromotion $savePromotion): RedirectResponse
    {
        return $this->save($request, $savePromotion, $promotion);
    }

    private function save(PromotionRequest $request, SavePromotion $savePromotion, ?Promotion $promotion): RedirectResponse
    {
        Gate::authorize(CatalogueItem::VIEW_PERMISSION);
        Gate::authorize(Promotion::UPDATE_PERMISSION);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $saved = $savePromotion->handle($user, $promotion, $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Promotion ":name" saved.', ['name' => $saved->name])]);

        return to_route('catalogue.promotions.index');
    }
}
