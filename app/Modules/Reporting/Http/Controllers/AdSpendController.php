<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\ExportList;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Queries\ListQuery;
use App\Modules\Reporting\Actions\DeleteAdSpend;
use App\Modules\Reporting\Actions\SaveAdSpend;
use App\Modules\Reporting\Http\Requests\AdSpendRequest;
use App\Modules\Reporting\Models\AdSpend;
use App\Modules\Reporting\Queries\AdSpendChoices;
use App\Modules\Reporting\Queries\AdSpendList;
use App\Modules\Reporting\Queries\Reports;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * What was spent on ads, entered by hand or imported (DES-0024 "Ad spend",
 * #62). The routes check the permissions.
 */
class AdSpendController extends Controller
{
    public function index(Request $request, #[CurrentUser] User $user, ListQuery $listQuery, ImporterRegistry $importers, AdSpendChoices $choices, Reports $reports): InertiaResponse
    {
        return Inertia::render('reporting/ad-spend', [
            ...$listQuery->page($request, AdSpendList::KEY),
            'reports' => $reports->isAllowed($user) ? $reports->links() : [],
            'channels' => $choices->channels(),
            'campaigns' => fn (): array => $user->can(AdSpend::UPDATE_PERMISSION) ? $choices->campaigns($user) : [],
            'importer' => $importers->getForRecords($user, AdSpend::ALIAS)?->key(),
            'canUpdate' => $user->can(AdSpend::UPDATE_PERMISSION),
        ]);
    }

    /**
     * One entry, as the form takes it.
     */
    public function show(AdSpend $spend): JsonResponse
    {
        return response()->json([
            'id' => $spend->id,
            'first_day' => $spend->first_day,
            'last_day' => $spend->last_day,
            'channel' => $spend->channel,
            'campaign' => $spend->campaign,
            'amount' => $spend->amount->storageValue(),
            'note' => $spend->note,
        ]);
    }

    public function store(AdSpendRequest $request, #[CurrentUser] User $user, SaveAdSpend $saveAdSpend): RedirectResponse
    {
        $saveAdSpend->handle($user, $request->toData());

        return $this->done(__('Ad spend added.'));
    }

    public function update(AdSpendRequest $request, #[CurrentUser] User $user, AdSpend $spend, SaveAdSpend $saveAdSpend): RedirectResponse
    {
        $saveAdSpend->handle($user, $request->toData(), $spend);

        return $this->done(__('Ad spend saved.'));
    }

    public function destroy(AdSpend $spend, DeleteAdSpend $deleteAdSpend): RedirectResponse
    {
        $deleteAdSpend->handle($spend);

        return $this->done(__('Ad spend deleted.'));
    }

    public function export(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, AdSpendList::KEY);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(fallback: route('reporting.ad-spend.index'));
    }
}
