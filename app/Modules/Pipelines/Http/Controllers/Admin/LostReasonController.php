<?php

namespace App\Modules\Pipelines\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Actions\ArchiveLostReason;
use App\Modules\Pipelines\Actions\CreateLostReason;
use App\Modules\Pipelines\Actions\ReorderLostReasons;
use App\Modules\Pipelines\Actions\UnarchiveLostReason;
use App\Modules\Pipelines\Actions\UpdateLostReason;
use App\Modules\Pipelines\Http\Requests\LostReasonRequest;
use App\Modules\Pipelines\Http\Requests\ReorderRequest;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The lost-reasons admin page and its writes (DES-0007, #35, TASK-0056; the
 * page comes in TASK-0074). Routes require `pipelines.pipeline.update`.
 */
class LostReasonController extends Controller
{
    public function index(): Response
    {
        $lostDeals = Deal::query()
            ->whereNotNull('lost_reason_id')
            ->groupBy('lost_reason_id')
            ->pluck(DB::raw('count(*)'), 'lost_reason_id');

        return Inertia::render('pipelines/admin/lost-reasons', [
            'reasons' => LostReason::query()->orderBy('position')->orderBy('id')->get()->map(fn (LostReason $reason): array => [
                'id' => $reason->id,
                'key' => $reason->key,
                'label' => $reason->label,
                'requiresNote' => $reason->requires_note,
                'archived' => $reason->isArchived(),
                'deals' => (int) ($lostDeals[$reason->id] ?? 0),
            ])->values()->all(),
        ]);
    }

    public function store(LostReasonRequest $request, CreateLostReason $createLostReason): RedirectResponse
    {
        $reason = $createLostReason->handle($this->actor($request), $request->string('label')->toString(), $request->boolean('requires_note'));

        return $this->saved(__(':reason added.', ['reason' => $reason->label]));
    }

    public function update(LostReasonRequest $request, LostReason $reason, UpdateLostReason $updateLostReason): RedirectResponse
    {
        $reason = $updateLostReason->handle($this->actor($request), $reason, $request->string('label')->toString(), $request->boolean('requires_note'));

        return $this->saved(__(':reason saved.', ['reason' => $reason->label]));
    }

    public function reorder(ReorderRequest $request, ReorderLostReasons $reorderLostReasons): RedirectResponse
    {
        $reorderLostReasons->handle($this->actor($request), $request->ids());

        return $this->saved(__('Order of the reasons saved.'));
    }

    public function archive(Request $request, LostReason $reason, ArchiveLostReason $archiveLostReason): RedirectResponse
    {
        $archiveLostReason->handle($this->actor($request), $reason);

        return $this->saved(__(':reason archived.', ['reason' => $reason->label]));
    }

    public function unarchive(Request $request, LostReason $reason, UnarchiveLostReason $unarchiveLostReason): RedirectResponse
    {
        $unarchiveLostReason->handle($this->actor($request), $reason);

        return $this->saved(__(':reason restored.', ['reason' => $reason->label]));
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('pipelines.lost-reasons.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
