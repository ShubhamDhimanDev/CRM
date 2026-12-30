<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Access\ChatAccess;
use App\Modules\Communications\Actions\SendChatReply;
use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Data\ChatTemplate;
use App\Modules\Communications\Enums\ChatFilter;
use App\Modules\Communications\Http\Requests\ChatReplyRequest;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatDetail;
use App\Modules\Communications\Queries\ChatList;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Communications\Queries\ChatTemplates;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The chats with customers in messaging apps (DES-0036, #11): a list, the
 * chosen chat beside it, and answering. The page asks for both again every
 * few seconds.
 */
class ChatController extends Controller
{
    public function __construct(
        private readonly ChatAccess $access,
        private readonly ChatList $chatList,
        private readonly ChatProviders $providers,
    ) {}

    public function index(Request $request): Response
    {
        return $this->page($request, $this->actor($request), null);
    }

    public function show(Request $request, Chat $chat, ChatDetail $chatDetail): Response
    {
        $user = $this->reader($request, $chat);

        return $this->page($request, $user, fn (): array => $chatDetail->handle($user, $chat, $request->integer('messages', ChatDetail::PAGE)));
    }

    /**
     * The approved templates, which the page loads when they are needed.
     */
    public function templates(Request $request, Chat $chat, ChatTemplates $chatTemplates): JsonResponse
    {
        $this->reader($request, $chat);

        try {
            $templates = $chatTemplates->for($chat);
        } catch (ChatFailed $exception) {
            return response()->json(['templates' => [], 'problem' => $exception->getMessage()]);
        }

        return response()->json([
            'templates' => array_map(fn (ChatTemplate $template): array => [
                'name' => $template->name,
                'language' => $template->language,
                'body' => $template->body,
                'valueCount' => $template->valueCount,
            ], $templates),
            'problem' => null,
        ]);
    }

    public function reply(ChatReplyRequest $request, Chat $chat, SendChatReply $sendChatReply): RedirectResponse
    {
        $user = $this->reader($request, $chat);
        /** @var array{key: string, text?: string|null, template?: array{name: string, language: string}|null, values?: list<string>|null} $data */
        $data = $request->validated();

        if (isset($data['template'])) {
            $sendChatReply->template($user, $chat, $data['template']['name'], $data['template']['language'], $data['values'] ?? [], $data['key']);
        } else {
            $sendChatReply->text($user, $chat, (string) ($data['text'] ?? ''), $data['key']);
        }

        return back();
    }

    /**
     * Only what was on the screen counts as read: a message that came in
     * since stays unread.
     */
    public function markRead(Request $request, Chat $chat): RedirectResponse
    {
        $this->reader($request, $chat);
        $request->validate(['last_message_id' => ['required', 'integer']]);
        $isLatest = ! ChatMessage::query()->where('chat_id', $chat->id)->where('id', '>', $request->integer('last_message_id'))->exists();

        if ($isLatest) {
            $chat->update(['unread_count' => 0]);
        }

        return back();
    }

    public function setDone(Request $request, Chat $chat): RedirectResponse
    {
        $this->reader($request, $chat);
        $request->validate(['is_done' => ['required', 'boolean']]);
        $isDone = $request->boolean('is_done');

        $chat->update($isDone ? ['done_at' => now(), 'unread_count' => 0] : ['done_at' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $isDone
            ? __('The chat is done. It opens again when the customer writes.')
            : __('The chat is open again.')]);

        return back();
    }

    /**
     * What a customer sent. Only pictures are shown in the page; anything
     * else is a download, so nothing of a stranger runs here.
     */
    public function file(Request $request, Chat $chat, ChatMessage $message): StreamedResponse
    {
        $this->reader($request, $chat);
        $file = $message->file;
        abort_if($message->chat_id !== $chat->id || ! isset($file['path']), 404);

        $disk = Storage::disk(StoreDocument::DISK);
        abort_unless($disk->exists($file['path']), 404);

        $extension = ChatMessage::PICTURES[$file['type']] ?? null;
        $isShown = $extension !== null && ! $request->boolean('download');

        return $disk->response(
            $file['path'],
            $file['name'] ?? ($extension === null ? "chat-{$message->id}" : "chat-{$message->id}.{$extension}"),
            [
                'Content-Type' => $isShown ? $file['type'] : 'application/octet-stream',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            $isShown ? 'inline' : 'attachment',
        );
    }

    /**
     * @param  (callable(): array<string, mixed>)|null  $chat
     */
    private function page(Request $request, User $user, ?callable $chat): Response
    {
        $filter = ChatFilter::tryFrom($request->string('filter')->toString()) ?? ChatFilter::Open;
        $search = $request->string('search')->limit(100, '')->toString();

        return Inertia::render('communications/chats', [
            'list' => fn (): array => $this->chatList->handle($user, $filter, $search, $request->integer('limit', ChatList::PAGE)),
            'filter' => $filter->value,
            'filters' => array_map(fn (ChatFilter $filter): array => ['value' => $filter->value, 'label' => __($filter->label())], ChatFilter::cases()),
            'search' => $search,
            'chat' => $chat ?? null,
            'isConnected' => fn (): bool => $this->providers->available() !== [],
            'connectUrl' => $user->can('integrations.connection.manage') ? route('integrations.connections.index', absolute: false) : null,
        ]);
    }

    private function reader(Request $request, Chat $chat): User
    {
        $user = $this->actor($request);
        abort_unless($this->access->mayUse($user, $chat), 403);

        return $user;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
