<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Catalogue\Actions\ArchiveItem;
use App\Modules\Catalogue\Actions\CreateItem;
use App\Modules\Catalogue\Actions\UnarchiveItem;
use App\Modules\Catalogue\Actions\UpdateItem;
use App\Modules\Catalogue\Http\Requests\ItemRequest;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\ItemDetails;
use App\Modules\Catalogue\Queries\ItemList;
use App\Modules\Catalogue\Queries\LatestPriceChange;
use App\Modules\Catalogue\Queries\StockHistory;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The catalogue list, the item page and the writes of the item form
 * (DES-0009 "Catalogue"; pages in TASK-0096). An item and its custom field
 * values are saved in one transaction.
 */
class ItemController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, CustomFields $customFields, ListExport $listExport, ItemDetails $details, ImporterRegistry $importers, LatestPriceChange $latestPriceChange): Response
    {
        $user = $this->actor($request);

        return Inertia::render('catalogue/index', [
            ...$listQuery->page($request, ItemList::KEY),
            'customFieldLayout' => $customFields->layoutFor(CatalogueItem::ALIAS),
            'tax' => $details->tax(),
            'importer' => $importers->getForRecords($user, CatalogueItem::ALIAS)?->key(),
            'priceChange' => fn (): ?array => $latestPriceChange->handle($user),
            'can' => [
                ...$this->abilities($user),
                'export' => $listExport->isAllowed($user, ItemList::KEY),
            ],
        ]);
    }

    public function show(Request $request, CatalogueItem $item, CustomFields $customFields, ItemDetails $details, StockHistory $stockHistory): Response
    {
        Gate::authorize(CatalogueItem::VIEW_PERMISSION);
        $user = $this->actor($request);

        return Inertia::render('catalogue/show', [
            'item' => $details->handle($item, $user),
            'stockHistory' => $stockHistory->handle($item),
            'customFieldLayout' => $customFields->layoutFor(CatalogueItem::ALIAS, $item),
            'tax' => $details->tax($item),
            'can' => $this->abilities($user),
        ]);
    }

    public function store(ItemRequest $request, CreateItem $createItem): RedirectResponse
    {
        Gate::authorize(CatalogueItem::UPDATE_PERMISSION);
        $user = $this->actor($request);

        $item = DB::transaction(function () use ($request, $user, $createItem): CatalogueItem {
            $item = $createItem->handle($user, $request->toData());
            $item->saveCustomFields($request->customFieldValues() ?? [], $user);

            return $item;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':item added.', ['item' => $item->name])]);

        return to_route('catalogue.items.show', $item);
    }

    public function update(ItemRequest $request, CatalogueItem $item, UpdateItem $updateItem): RedirectResponse
    {
        Gate::authorize(CatalogueItem::UPDATE_PERMISSION);
        $user = $this->actor($request);

        DB::transaction(function () use ($request, $user, $item, $updateItem): void {
            $saved = $updateItem->handle($user, $item, $request->toData());
            $values = $request->customFieldValues();

            if ($values !== null) {
                $saved->saveCustomFields($values, $user);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Item saved.')]);

        return to_route('catalogue.items.show', $item);
    }

    public function archive(Request $request, CatalogueItem $item, ArchiveItem $archiveItem): RedirectResponse
    {
        Gate::authorize(CatalogueItem::UPDATE_PERMISSION);
        $archiveItem->handle($this->actor($request), $item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':item archived.', ['item' => $item->name])]);

        return back();
    }

    public function unarchive(Request $request, CatalogueItem $item, UnarchiveItem $unarchiveItem): RedirectResponse
    {
        Gate::authorize(CatalogueItem::UPDATE_PERMISSION);
        $unarchiveItem->handle($this->actor($request), $item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':item restored.', ['item' => $item->name])]);

        return back();
    }

    /**
     * @return array{update: bool, updateStock: bool, viewCost: bool}
     */
    private function abilities(User $user): array
    {
        return [
            'update' => $user->can(CatalogueItem::UPDATE_PERMISSION),
            'updateStock' => $user->can(CatalogueItem::UPDATE_STOCK_PERMISSION),
            'viewCost' => $user->can(CatalogueItem::VIEW_COST_PERMISSION),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
