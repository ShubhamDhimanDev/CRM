<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\RenderedDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows a PDF in the browser, for staff and for a customer's link. The caller
 * decided that the reader may see the document. Browsers and proxies keep no
 * copy.
 */
class RespondWithPdf
{
    private const array HEADERS = [
        'Content-Type' => 'application/pdf',
        'Cache-Control' => 'no-store, private',
        'X-Content-Type-Options' => 'nosniff',
    ];

    /**
     * @param  string  $path  Of a file `StoreDocument` kept
     */
    public function stored(string $path, string $fileName): Response
    {
        return Storage::disk(StoreDocument::DISK)->response($path, $fileName, self::HEADERS);
    }

    /**
     * @param  string|null  $fileName  Null for the name of the document itself
     */
    public function made(RenderedDocument $pdf, ?string $fileName = null): Response
    {
        return response($pdf->contents, headers: [
            ...self::HEADERS,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $fileName ?? $pdf->fileName()),
        ]);
    }
}
