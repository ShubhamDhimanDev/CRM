<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Actions\RecordPublicLinkView;
use App\Modules\Platform\Data\OpenedPublicLink;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens a public link with the handler its module registered (DES-0009
 * "Public links").
 */
class PublicLinkController extends Controller
{
    public function __invoke(Request $request, RecordPublicLinkView $recordView): Responsable|Response
    {
        $opened = OpenedPublicLink::of($request);

        if ($this->isCustomerView($request)) {
            $recordView->handle($opened->link);
            $opened->handler->viewed($opened->link, $opened->subject);
        }

        return $opened->handler->show($request, $opened->link, $opened->subject);
    }

    /**
     * Not a view: staff looking at the page, a page that refreshes itself,
     * and a program that only asks whether the address answers.
     */
    private function isCustomerView(Request $request): bool
    {
        return $request->user() === null
            && $request->isMethod('GET')
            && ! $request->hasHeader(Header::INERTIA)
            && ! $request->prefetch();
    }
}
