<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Access\ThreadAccess;
use App\Modules\Communications\Actions\MoveThread;
use App\Modules\Communications\Actions\SendUserEmail;
use App\Modules\Communications\Actions\SetThreadPrivate;
use App\Modules\Communications\Http\Requests\WriteEmailRequest;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Queries\ThreadDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * One email conversation (DES-0012). Every action asks `ThreadAccess`: the
 * gate would let the Owner into private ones.
 */
class EmailThreadController extends Controller
{
    public function __construct(private readonly ThreadAccess $access) {}

    public function show(Request $request, EmailThread $thread, ThreadDetail $threadDetail): JsonResponse
    {
        $user = $this->reader($request, $thread);

        return response()->json($threadDetail->handle($user, $thread, $request->integer('limit', ThreadDetail::PAGE)));
    }

    public function answer(WriteEmailRequest $request, EmailThread $thread, SendUserEmail $sendUserEmail): RedirectResponse
    {
        $user = $this->reader($request, $thread);
        abort_unless($this->access->isOwner($user, $thread), 403);

        $sendUserEmail->answer($user, $thread, $request->email());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The email is on its way.')]);

        return back();
    }

    public function move(Request $request, EmailThread $thread, TimelineTargetRegistry $targets, MoveThread $moveThread): RedirectResponse
    {
        $user = $this->reader($request, $thread);
        /** @var array{type?: string|null, id?: int|null} $data */
        $data = $request->validate([
            'type' => ['nullable', 'string', 'max:100', 'required_with:id'],
            'id' => ['nullable', 'integer', 'required_with:type'],
        ]);
        $record = null;

        if (isset($data['type'], $data['id'])) {
            [, $record] = $targets->resolve($data['type'], (int) $data['id']);
            Gate::authorize('view', $record);
        }

        $moveThread->handle($user, $thread, $record);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The conversation is moved.')]);

        return back();
    }

    public function setPrivate(Request $request, EmailThread $thread, SetThreadPrivate $setThreadPrivate): RedirectResponse
    {
        $user = $this->reader($request, $thread);
        abort_unless($this->access->isOwner($user, $thread), 403);
        $request->validate(['is_private' => ['required', 'boolean']]);
        $isPrivate = $request->boolean('is_private');

        $setThreadPrivate->handle($user, $thread, $isPrivate);

        Inertia::flash('toast', ['type' => 'success', 'message' => $isPrivate
            ? __('Only you can read this conversation now.')
            : __('Everybody who can see the contact or deal can read this conversation now.')]);

        return back();
    }

    private function reader(Request $request, EmailThread $thread): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->mayRead($user, $thread), 403);

        return $user;
    }
}
