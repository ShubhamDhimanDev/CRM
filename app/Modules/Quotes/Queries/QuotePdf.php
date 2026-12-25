<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\RenderedDocument;
use App\Modules\Quotes\Data\Settings\QuoteDefaultsSettings;
use App\Modules\Quotes\Documents\QuoteDocument;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The PDF of a quote (DES-0009 "PDF documents"): the stored file of a sent
 * quote, or a new one made from the draft. It stores nothing. Do not call it
 * inside a transaction, and authorise reading the quote first.
 */
class QuotePdf
{
    public function __construct(
        private readonly RenderDocument $renderDocument,
        private readonly QuoteStates $states,
        private readonly Settings $settings,
    ) {}

    /**
     * The dates a quote gets when it is sent now, as the business counts days.
     *
     * @return array{issue_date: string, valid_until: string}
     */
    public function dates(): array
    {
        $today = $this->states->today();

        return [
            'issue_date' => $today,
            'valid_until' => CarbonImmutable::parse($today)->addDays($this->settings->get(QuoteDefaultsSettings::class)->valid_days)->toDateString(),
        ];
    }

    /**
     * How the draft would look if it were sent today, marked as a draft.
     */
    public function preview(Quote $draft): RenderedDocument
    {
        return $this->render($draft, QuoteStatus::Draft, $this->dates());
    }

    /**
     * The document the customer gets when the draft is sent with these dates.
     *
     * @param  array{issue_date: string, valid_until: string}  $dates
     */
    public function final(Quote $draft, array $dates): RenderedDocument
    {
        return $this->render($draft, QuoteStatus::Sent, $dates);
    }

    /**
     * Where the PDF of a sent quote is kept, or null when it has none or the
     * file is gone.
     */
    public function storedPath(Quote $quote): ?string
    {
        return $quote->pdf_path !== null && Storage::disk(StoreDocument::DISK)->exists($quote->pdf_path) ? $quote->pdf_path : null;
    }

    /**
     * The file name customers and staff see.
     */
    public function fileName(Quote $quote): string
    {
        return (new RenderedDocument(QuoteDocument::KEY, $quote->id, __('Quote'), $quote->number, ''))->fileName();
    }

    /**
     * @param  array{issue_date: string, valid_until: string}  $dates
     */
    private function render(Quote $draft, QuoteStatus $status, array $dates): RenderedDocument
    {
        // On a copy, so that nobody saves these values by accident.
        return $this->renderDocument->handle(QuoteDocument::KEY, (clone $draft)->fill([...$dates, 'status' => $status]));
    }
}
