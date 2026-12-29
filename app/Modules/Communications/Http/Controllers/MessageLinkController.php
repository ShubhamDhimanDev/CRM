<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Actions\RecordMessageOpened;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * The addresses in an email to a customer (DES-0025, #55), who is not signed
 * in; the token in them names the email.
 */
class MessageLinkController extends Controller
{
    /**
     * One transparent pixel.
     */
    private const string PICTURE = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /**
     * Always the same picture, whether or not the email is known.
     */
    public function opened(string $token, RecordMessageOpened $recordMessageOpened): Response
    {
        rescue(fn () => $recordMessageOpened->handle($token));

        return response((string) base64_decode(self::PICTURE), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * Opening the page changes nothing, because mail filters open every link.
     */
    public function show(Request $request, string $token, MarketingConsent $consent, Settings $settings): BaseResponse
    {
        $message = $this->message($token);

        return $this->guarded($message === null
            ? Inertia::render('public/link-invalid', ['reason' => null])->toResponse($request)->setStatusCode(Response::HTTP_GONE)
            : Inertia::render('communications/public/unsubscribe', [
                'token' => $token,
                'isUnsubscribed' => ! $consent->allowsAddress($message->contact_id, $message->to_address),
                'contact' => $settings->get(BusinessSettings::class)->contact(),
            ])->toResponse($request));
    }

    /**
     * From the page, or straight from a mail program with its own unsubscribe
     * button (RFC 8058), which follows no redirect and has no session.
     */
    public function unsubscribe(Request $request, string $token, OptOutOfMarketing $optOut): BaseResponse
    {
        $message = $this->message($token);

        if ($message !== null) {
            $optOut->throughMessage($message);
        }

        return $this->guarded($request->input('List-Unsubscribe') === 'One-Click'
            ? response('', Response::HTTP_OK)
            : to_route('communications.unsubscribe.show', ['token' => $token]));
    }

    private function message(string $token): ?CustomerMessage
    {
        return CustomerMessage::query()->where('link_token', $token)->where('is_marketing', true)->first();
    }

    /**
     * The address is the key, so nothing names it elsewhere or keeps the page.
     */
    private function guarded(BaseResponse $response): BaseResponse
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
