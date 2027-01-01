<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ai\Actions\DraftReply;
use App\Modules\Ai\Contracts\TextModelFailed;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Queries\MayAnswer;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Drafts an answer for the composer of a chat or an email conversation while
 * the user waits (DES-0045). Open to whoever may answer there.
 */
class ReplyDraftController extends Controller
{
    private const int NOTES_MAX = 5000;

    public function __construct(private readonly DraftReply $draftReply) {}

    public function chat(Request $request, Chat $chat, MayAnswer $mayAnswer): JsonResponse
    {
        $user = $this->actor($request);
        abort_unless($mayAnswer->chat($user, $chat), 403);

        return $this->answer($request, fn (?string $notes): string => $this->draftReply->forChat($user, $chat, $notes));
    }

    public function email(Request $request, EmailThread $thread, MayAnswer $mayAnswer): JsonResponse
    {
        $user = $this->actor($request);
        abort_unless($mayAnswer->email($user, $thread), 403);

        return $this->answer($request, fn (?string $notes): string => $this->draftReply->forEmail($user, $thread, $notes));
    }

    /**
     * @param  Closure(string|null): string  $draft
     */
    private function answer(Request $request, Closure $draft): JsonResponse
    {
        /** @var array{notes?: string|null} $data */
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX]]);

        try {
            return response()->json(['text' => $draft($data['notes'] ?? null), 'problem' => null]);
        } catch (TextModelFailed $exception) {
            return response()->json(['text' => null, 'problem' => $exception->getMessage()]);
        }
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
