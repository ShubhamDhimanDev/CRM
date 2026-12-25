<?php

namespace App\Modules\Quotes\Http;

use App\Modules\Platform\Actions\RespondWithPdf;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\QuotePdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the PDF of a quote in the browser, for staff and for the customer's
 * link. The caller decided that the reader may see the quote.
 */
class QuotePdfResponse
{
    public function __construct(
        private readonly QuotePdf $quotePdf,
        private readonly RespondWithPdf $respondWithPdf,
    ) {}

    /**
     * The file that was sent, or 404 when there is none.
     */
    public function stored(Quote $quote): Response
    {
        return $this->respondWithPdf->stored($this->quotePdf->storedPath($quote) ?? abort(404), $this->quotePdf->fileName($quote));
    }

    /**
     * A draft as it would look today; of any other quote the file that was
     * sent.
     */
    public function current(Quote $quote): Response
    {
        return $quote->status === QuoteStatus::Draft ? $this->respondWithPdf->made($this->quotePdf->preview($quote)) : $this->stored($quote);
    }
}
