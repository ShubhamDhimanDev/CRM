<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Platform\Data\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's notification centre (DES-0008 "Notification
 * centre"). Every query is limited to the user's own notifications, so
 * another user's notification is a 404 for everyone, the Owner included
 * (a policy would not do: the Owner passes every ability, DES-0003 A1).
 */
class NotificationController
{
    /**
     * Notifications per page of the list.
     */
    public const int PER_PAGE = 20;

    /**
     * The list, newest first, with cursor pagination.
     */
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $page = Notification::query()
            ->ownedBy($user)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE, ['id', 'data', 'read_at', 'created_at']);

        return Inertia::render('notifications/index', [
            'notifications' => CursorPage::of($page, fn (Notification $notification): array => [
                'id' => $notification->id,
                'typeKey' => $notification->data['type_key'] ?? null,
                'title' => $notification->data['title'] ?? '',
                'body' => $notification->data['body'] ?? null,
                'url' => $notification->data['url'] ?? null,
                'readAt' => $notification->read_at?->toIso8601String(),
                'createdAt' => $notification->created_at?->toIso8601String(),
            ]),
            'unreadCount' => $this->unread($user),
        ]);
    }

    /**
     * The number of unread notifications, for polling.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->unread($this->user($request))]);
    }

    /**
     * Marks one of the user's notifications read.
     */
    public function markRead(Request $request, string $notification): RedirectResponse|HttpResponse
    {
        Notification::query()
            ->ownedBy($this->user($request))
            ->whereKey($notification)
            ->firstOrFail()
            ->markAsRead();

        return $this->done($request);
    }

    /**
     * Marks every unread notification of the user read.
     */
    public function markAllRead(Request $request): RedirectResponse|HttpResponse
    {
        Notification::query()
            ->ownedBy($this->user($request))
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $this->done($request);
    }

    private function unread(User $user): int
    {
        return Notification::query()->ownedBy($user)->whereNull('read_at')->count();
    }

    /**
     * No content for a JSON request, else back to the page the user was on.
     */
    private function done(Request $request): RedirectResponse|HttpResponse
    {
        return $request->expectsJson() ? response()->noContent() : back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
