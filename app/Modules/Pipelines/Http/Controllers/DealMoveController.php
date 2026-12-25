<?php

namespace App\Modules\Pipelines\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Actions\MoveDealToPipeline;
use App\Modules\Pipelines\Actions\MoveDealToStage;
use App\Modules\Pipelines\Actions\SaveMoveFields;
use App\Modules\Pipelines\Http\Requests\MoveDealRequest;
use App\Modules\Pipelines\Models\Deal;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Moves an open deal to another stage or pipeline (DES-0007 "Request / data
 * flow", #21), from the board and the deal page. Neither route reaches a
 * won or lost stage. Fields sent along are saved first, in the same
 * transaction, so a refused move changes nothing.
 */
class DealMoveController extends Controller
{
    public function __construct(private readonly SaveMoveFields $saveMoveFields) {}

    public function stage(MoveDealRequest $request, Deal $deal, MoveDealToStage $moveDealToStage): RedirectResponse
    {
        $this->move($request, $deal, fn (User $user, Deal $deal): Deal => $moveDealToStage->handle($user, $deal, (int) $request->stageId()));

        return back();
    }

    public function pipeline(MoveDealRequest $request, Deal $deal, MoveDealToPipeline $moveDealToPipeline): RedirectResponse
    {
        $deal = $this->move($request, $deal, fn (User $user, Deal $deal): Deal => $moveDealToPipeline->handle($user, $deal, $request->integer('pipeline_id'), $request->stageId()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':deal is now in :pipeline.', ['deal' => $deal->title, 'pipeline' => $deal->pipeline->name])]);

        return back();
    }

    /**
     * @param  Closure(User, Deal): Deal  $move
     */
    private function move(MoveDealRequest $request, Deal $deal, Closure $move): Deal
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('update', $deal);

        return DB::transaction(function () use ($request, $user, $deal, $move): Deal {
            $deal = $this->saveMoveFields->handle($user, $deal, $request->value(), $request->customFieldValues());

            return $move($user, $deal);
        });
    }
}
