<?php

namespace App\Modules\Billing\Http;

use App\Modules\Billing\Actions\StoreCreditNotePdf;
use App\Modules\Billing\Documents\CreditNoteDocument;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Platform\Actions\RespondWithPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the PDF of a credit note in the browser, made now when it is missing.
 * The caller decided that the reader may see it.
 */
class CreditNotePdfResponse
{
    public function __construct(
        private readonly StoreCreditNotePdf $storeCreditNotePdf,
        private readonly RespondWithPdf $respondWithPdf,
    ) {}

    public function handle(CreditNote $creditNote): Response
    {
        return $this->respondWithPdf->stored($this->storeCreditNotePdf->handle($creditNote), CreditNoteDocument::fileName($creditNote));
    }
}
