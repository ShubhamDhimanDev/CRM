<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\ItemDetails;
use App\Modules\Catalogue\Queries\ItemSearch;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Items for a quote or invoice line, as someone types.
 */
class ItemSearchController extends Controller
{
    public function __invoke(Request $request, ItemSearch $search, ItemDetails $details): JsonResponse
    {
        Gate::authorize(CatalogueItem::VIEW_PERMISSION);
        $request->validate(['search' => ['nullable', 'string', 'max:'.FullTextSearch::MAX_LENGTH]]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json([
            'items' => $search->offered($request->string('search')->toString())
                ->map(fn (CatalogueItem $item): array => $details->forLine($item, $user))
                ->values(),
        ]);
    }
}
