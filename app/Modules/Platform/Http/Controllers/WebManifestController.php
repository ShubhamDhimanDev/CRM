<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Queries\BrandAssets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The web app manifest (DES-0002 "PWA manifest", TASK-0035): what a phone or
 * computer shows for the installed CRM. Public, because browsers fetch it
 * without cookies; its route runs without the `web` group, so the answer
 * carries no session cookie and may be cached. The ETag is a hash of the
 * contents, so a brand change is picked up at the next check.
 */
class WebManifestController extends Controller
{
    public function __invoke(Request $request, BrandAssets $brandAssets): JsonResponse
    {
        $response = response()->json(
            $brandAssets->manifest(),
            headers: ['Content-Type' => 'application/manifest+json'],
            options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        $response->setEtag(hash('sha256', (string) $response->getContent()));
        $response->setPublic();
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
