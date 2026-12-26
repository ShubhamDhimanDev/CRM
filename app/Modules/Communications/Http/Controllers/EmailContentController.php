<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Access\ThreadAccess;
use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Queries\EmailContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What strangers wrote or attached (DES-0012 E6): the formatted version of an
 * email, for a frame without rights, and its files, as downloads only.
 */
class EmailContentController extends Controller
{
    public function __construct(
        private readonly ThreadAccess $access,
        private readonly EmailContent $content,
    ) {}

    /**
     * Scripts, forms and requests to other servers are refused by the
     * policy, also when the address is opened outside the frame. With
     * `images`, pictures of other servers and those inside the email are
     * shown.
     */
    public function show(Request $request, Email $email): Response
    {
        $this->authorizeReader($request, $email);
        abort_if($email->html === null, 404);

        $withImages = $request->boolean('images');
        $policy = [
            'sandbox allow-popups allow-popups-to-escape-sandbox',
            "default-src 'none'",
            "style-src 'unsafe-inline'",
            $withImages ? 'img-src https: data:' : 'img-src data:',
            "base-uri 'none'",
            "form-action 'none'",
            "frame-ancestors 'self'",
        ];

        return response($this->content->page($email, $withImages), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => implode('; ', $policy),
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function attachment(Request $request, Email $email, string $attachment): StreamedResponse|RedirectResponse
    {
        $this->authorizeReader($request, $email);
        $file = array_find($email->attachments ?? [], fn (array $file): bool => $file['id'] === $attachment);
        abort_if($file === null, 404);

        try {
            $contents = $this->content->file($email, $file);
        } catch (MailboxFailed $exception) {
            return $this->unavailable($exception->getMessage());
        }

        if ($contents === null) {
            return $this->unavailable(__('The file is no longer in the mailbox.'));
        }

        return response()->streamDownload(function () use ($contents): void {
            echo $contents;
        }, $file['name'], [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function unavailable(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }

    private function authorizeReader(Request $request, Email $email): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->mayRead($user, $email->thread), 403);
    }
}
