<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Catalogue\Queries\RunningPromotions;
use App\Modules\Pipelines\Actions\AdvanceDealToPurpose;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Data\RenderedDocument;
use App\Modules\Quotes\Data\SentQuote;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Events\QuoteSent;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use App\Modules\Quotes\Queries\FirstOrder;
use App\Modules\Quotes\Queries\QuotePdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends a draft to the customer (DES-0009 "Quotes", T7): it gets its dates,
 * its PDF and its link, replaces the quote it is a new version of, and moves
 * the deal on. From then on it cannot be changed. The email goes out after
 * that; `ResendQuote` sends it again. The caller authorises `send` on the
 * quote.
 *
 * The PDF is made before anything is locked. So a PDF that fails leaves the
 * draft as it was, and a draft that changed meanwhile is not sent.
 */
class SendQuote
{
    /**
     * The stage purpose the deal moves to.
     */
    public const string STAGE_PURPOSE = 'quotes.quote_sent';

    public function __construct(
        private readonly QuotePdf $quotePdf,
        private readonly StoreDocument $storeDocument,
        private readonly EmailQuote $emailQuote,
        private readonly SupersedeQuote $supersedeQuote,
        private readonly AdvanceDealToPurpose $advanceDealToPurpose,
        private readonly QuoteTimeline $timeline,
        private readonly RunningPromotions $runningPromotions,
        private readonly FirstOrder $firstOrder,
    ) {}

    /**
     * @param  string|null  $message  What the sender writes above the text of the email
     *
     * @throws ValidationException keyed `quote`, `deal`, `lines` or `message`
     */
    public function handle(?User $actor, Quote $quote, ?string $message = null): SentQuote
    {
        $note = $this->emailQuote->note($message);
        $draft = Quote::query()->with('lines')->findOrFail($quote->id);

        $this->ensureCanBeSent($draft);

        $content = $this->fingerprint($draft);
        $dates = $this->quotePdf->dates();

        try {
            $pdf = $this->quotePdf->final($draft, $dates);
        } catch (Throwable $exception) {
            throw $this->pdfFailed($exception);
        }

        $sent = DB::transaction(function () use ($actor, $draft, $content, $dates, $pdf): Quote {
            $deal = CreateQuote::lockOpenDeal($draft->deal_id);
            $quote = Quote::query()->with('lines')->lockForUpdate()->findOrFail($draft->id);

            $this->ensureCanBeSent($quote);

            if ($this->fingerprint($quote) !== $content) {
                throw ValidationException::withMessages(['quote' => __('Someone changed this quote meanwhile. Check it and send it again.')]);
            }

            $quote->fill([
                ...$dates,
                'status' => QuoteStatus::Sent,
                'sent_at' => now(),
                'pdf_path' => $this->store($pdf),
            ])->save();

            $this->emailQuote->link($quote);
            $this->timeline->sent($quote, $actor);

            if ($quote->revised_from_id !== null) {
                $this->supersedeQuote->handle($quote->revised_from_id, $quote, $actor);
            }

            $this->advanceDealToPurpose->handle($deal, self::STAGE_PURPOSE);

            DB::afterCommit(fn () => QuoteSent::dispatch($quote->id, $actor?->id));

            return $quote;
        });

        return new SentQuote($sent, $this->emailQuote->handle($sent, $actor, $note));
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanBeSent(Quote $quote): void
    {
        if ($quote->status !== QuoteStatus::Draft) {
            throw ValidationException::withMessages(['quote' => __('Only a draft can be sent. This quote is not a draft any more.')]);
        }

        if ($quote->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('Add at least one line before you send the quote.')]);
        }

        $this->ensurePromotionsCount($quote);
    }

    /**
     * A draft can wait until a promotion is over (DES-0027). Saving it again
     * works its prices out anew, which a person should see before the customer.
     *
     * @throws ValidationException
     */
    private function ensurePromotionsCount(Quote $quote): void
    {
        $names = $quote->lines->whereNotNull('promotion_id')->pluck('promotion_name', 'promotion_id')->all();

        if ($quote->promotion_id !== null) {
            $names[$quote->promotion_id] = $quote->promotion_name;
        }

        if ($names === []) {
            return;
        }

        $over = array_diff_key($names, array_flip($this->runningPromotions->get()->modelKeys()));

        if ($over === [] && $quote->promotion_id !== null && ! $this->firstOrder->isFirst($quote)) {
            $over = [$quote->promotion_name];
        }

        if ($over !== []) {
            throw ValidationException::withMessages(['quote' => __('The promotion ":name" no longer applies to this quote. Edit the quote, save it to get the new prices and send it again.', ['name' => (string) reset($over)])]);
        }
    }

    /**
     * What the quote holds, to notice a change between making the PDF and
     * sending it.
     */
    private function fingerprint(Quote $quote): string
    {
        return hash('sha256', serialize([$quote->getRawOriginal(), $quote->lines->map(fn (QuoteLine $line): mixed => $line->getRawOriginal())->all()]));
    }

    /**
     * Under the lock, so that a second click cannot write over the file of
     * the quote that was sent.
     *
     * @throws ValidationException
     */
    private function store(RenderedDocument $pdf): string
    {
        try {
            return $this->storeDocument->handle($pdf);
        } catch (Throwable $exception) {
            throw $this->pdfFailed($exception);
        }
    }

    private function pdfFailed(Throwable $exception): ValidationException
    {
        report($exception);

        return ValidationException::withMessages(['quote' => __('The PDF could not be made, so the quote was not sent. Try again. If it keeps failing, tell your administrator.')]);
    }
}
