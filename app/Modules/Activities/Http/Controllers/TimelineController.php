<?php

namespace App\Modules\Activities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activities\Actions\AddNote;
use App\Modules\Activities\Actions\DeleteCallLog;
use App\Modules\Activities\Actions\DeleteNote;
use App\Modules\Activities\Actions\LogCall;
use App\Modules\Activities\Actions\UpdateNote;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Http\Requests\CallLogRequest;
use App\Modules\Activities\Http\Requests\NoteRequest;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Queries\Telephony;
use App\Modules\Activities\Queries\Timeline;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The timeline of a deal or contact and its notes and call logs (DES-0007
 * "Timeline and tasks", K17). Viewing the record allows reading its
 * timeline and adding entries to it.
 */
class TimelineController extends Controller
{
    public function __construct(private readonly TimelineTargetRegistry $targets) {}

    /**
     * A page of a timeline, which the record's page loads by itself and as
     * the user scrolls, with the choices of the call form.
     */
    public function index(Request $request, string $target, int $id, Timeline $timeline, Telephony $telephony): JsonResponse
    {
        $user = $this->actor($request);
        [, $record] = $this->targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $cursor = $request->query('cursor');

        return response()->json([
            ...$timeline->page($user, $record, is_string($cursor) ? $cursor : null),
            'callOptions' => [
                'directions' => array_map(fn (CallDirection $direction): array => ['value' => $direction->value, 'label' => $direction->label()], CallDirection::cases()),
                'outcomes' => array_map(fn (CallOutcome $outcome): array => ['value' => $outcome->value, 'label' => $outcome->label()], CallOutcome::cases()),
            ],
            'clickToCall' => $telephony->stateFor($user),
        ]);
    }

    public function storeNote(NoteRequest $request, string $target, int $id, AddNote $addNote): RedirectResponse
    {
        $user = $this->actor($request);
        [$timelineTarget, $record] = $this->targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $addNote->handle($user, $timelineTarget, $record, $request->string('body')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Note added.')]);

        return back();
    }

    public function updateNote(NoteRequest $request, Activity $note, UpdateNote $updateNote): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $note);

        $updateNote->handle($user, $note, $request->string('body')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Note saved.')]);

        return back();
    }

    public function destroyNote(Request $request, Activity $note, DeleteNote $deleteNote): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('delete', $note);

        $deleteNote->handle($user, $note);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Note deleted.')]);

        return back();
    }

    public function storeCall(CallLogRequest $request, string $target, int $id, LogCall $logCall): RedirectResponse
    {
        $user = $this->actor($request);
        [$timelineTarget, $record] = $this->targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $logCall->handle(
            $user,
            $timelineTarget,
            $record,
            $request->enum('direction', CallDirection::class) ?? CallDirection::Outbound,
            $request->enum('outcome', CallOutcome::class) ?? CallOutcome::Connected,
            $request->filled('duration_minutes') ? $request->integer('duration_minutes') : null,
            $request->filled('body') ? $request->string('body')->toString() : null,
            $request->filled('occurred_at') ? CarbonImmutable::parse($request->string('occurred_at')->toString())->utc() : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Call logged.')]);

        return back();
    }

    public function destroyCall(Request $request, Activity $call, DeleteCallLog $deleteCallLog): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('delete', $call);

        $deleteCallLog->handle($user, $call);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Call log deleted.')]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
