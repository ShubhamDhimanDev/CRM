<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Documents\CreditNoteDocument;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Support\Facades\Storage;

/**
 * Makes sure a credit note has its PDF: keeps the stored one, else makes it
 * from the values the credit note was issued with. Do not call it inside a
 * transaction, and authorise reading the credit note first.
 */
class StoreCreditNotePdf
{
    public function __construct(
        private readonly RenderDocument $renderDocument,
        private readonly StoreDocument $storeDocument,
    ) {}

    /**
     * @return string The path on the private disk
     */
    public function handle(CreditNote $creditNote): string
    {
        $path = $creditNote->pdf_path;

        if ($path === null || ! Storage::disk(StoreDocument::DISK)->exists($path)) {
            $path = $this->storeDocument->handle($this->renderDocument->handle(CreditNoteDocument::KEY, $creditNote->loadMissing(['lines', 'invoice'])));
            $creditNote->update(['pdf_path' => $path]);
        }

        return $path;
    }
}
