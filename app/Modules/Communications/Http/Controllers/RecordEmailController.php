<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Actions\SendUserEmail;
use App\Modules\Communications\Http\Requests\WriteEmailRequest;
use App\Modules\Communications\Queries\ComposerTemplates;
use App\Modules\Communications\Queries\MailboxOf;
use App\Modules\Communications\Queries\MailboxProviders;
use App\Modules\Communications\Queries\ThreadsOfRecord;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The emails of a contact or deal, which its page loads by itself, and
 * writing one from there (DES-0012). Viewing the record allows reading its
 * conversations; writing also takes `communications.mailbox.connect`.
 */
class RecordEmailController extends Controller
{
    public function __construct(private readonly TimelineTargetRegistry $targets) {}

    public function index(
        Request $request,
        string $target,
        int $id,
        ThreadsOfRecord $threadsOfRecord,
        MailboxOf $mailboxOf,
        MailboxProviders $providers,
        ComposerTemplates $templates,
    ): JsonResponse {
        $user = $this->actor($request);
        [$timelineTarget, $record] = $this->targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $contact = $this->contactOf($timelineTarget, $record);
        $canWrite = $contact !== null && $user->can(ConnectMailbox::PERMISSION);
        $mailbox = $canWrite ? $mailboxOf->user($user->id) : null;
        $isWorking = $mailbox !== null && $providers->working($mailbox) !== null;

        return response()->json([
            ...$threadsOfRecord->handle($user, $timelineTarget, $record, $request->integer('limit', ThreadsOfRecord::PAGE)),
            'composer' => $canWrite && ($mailbox !== null || $providers->available() !== []) ? [
                'from' => $isWorking ? $mailbox->address : null,
                'to' => $contact->email,
                'templates' => $isWorking ? $templates->for($record) : [],
            ] : null,
        ]);
    }

    public function store(WriteEmailRequest $request, string $target, int $id, SendUserEmail $sendUserEmail): RedirectResponse
    {
        $user = $this->actor($request);
        [$timelineTarget, $record] = $this->targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $contact = $this->contactOf($timelineTarget, $record);
        abort_if($contact === null, 404);

        $sendUserEmail->start($user, $record, $contact, $request->email());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The email is on its way.')]);

        return back();
    }

    /**
     * The text of a template for this record, to go on writing from.
     */
    public function template(Request $request, string $target, int $id, string $template, ComposerTemplates $templates): JsonResponse
    {
        [$timelineTarget, $record] = $this->targets->resolve($target, $id);
        Gate::authorize('view', $record);

        $contact = $this->contactOf($timelineTarget, $record);
        $rendered = $contact === null ? null : $templates->render($template, $record, $contact);
        abort_if($rendered === null, 404);

        return response()->json(['subject' => $rendered->subject, 'text' => $rendered->text]);
    }

    private function contactOf(TimelineTarget $target, Model $record): ?Contact
    {
        return Contact::query()->find($target->contactIdOf($record));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
