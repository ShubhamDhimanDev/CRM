<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Models\PublicLink;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a customer sees behind one kind of public link (DES-0009 "Public
 * links"). Register the class in `PublicLinkRegistry`.
 *
 * Nobody is signed in on these pages: send only what the customer may see.
 * A module's further addresses, such as `POST /p/{token}/accept`, carry the
 * middleware `throttle:public-links` and `public_link:<purpose>` and read the
 * link with `OpenedPublicLink::of($request)`.
 */
interface PublicLinkHandler
{
    /**
     * `<module-key>.<name>`, for example `billing.invoice_view`.
     */
    public static function purpose(): string;

    /**
     * Whether the state of the document lets the link open it.
     */
    public function allows(PublicLink $link, Model $subject): bool;

    /**
     * What to tell a customer whose link no longer opens the document, for
     * example that a quote was replaced; null for the general words. Called
     * for revoked, expired and refused links. Only someone with the link reads
     * it, but say no more than they need.
     */
    public function closedReason(PublicLink $link, Model $subject): ?string;

    /**
     * The customer opened the link. Called before `show()` on every counted
     * view, not for a signed-in user.
     */
    public function viewed(PublicLink $link, Model $subject): void;

    /**
     * An Inertia page from a folder `public/` gets the layout of public pages.
     */
    public function show(Request $request, PublicLink $link, Model $subject): Responsable|Response;
}
