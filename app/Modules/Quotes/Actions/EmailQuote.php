<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\QuotePdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * The customer's side of sending a quote, shared by `SendQuote` and
 * `ResendQuote`: the link and the email with the stored PDF.
 */
class EmailQuote
{
    public const string TEMPLATE = 'quote_sent';

    public const int NOTE_MAX = 2000;

    /**
     * For this many days after the quote expired the link still says so.
     */
    private const int LINK_DAYS_AFTER_EXPIRY = 30;

    public function __construct(
        private readonly IssuePublicLink $issuePublicLink,
        private readonly SendCustomerMessage $sendCustomerMessage,
        private readonly QuotePdf $quotePdf,
        private readonly Settings $settings,
    ) {}

    /**
     * @return string|null What the sender wrote, or null for nothing
     *
     * @throws ValidationException keyed `message`
     */
    public function note(?string $message): ?string
    {
        $note = trim((string) $message);

        Validator::make(['message' => $note], ['message' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        return $note === '' ? null : $note;
    }

    /**
     * The link of the sent quote: the one it has, or a new one.
     *
     * @param  CarbonImmutable|null  $atLeastUntil  Lets the link of an old quote work until then
     */
    public function link(Quote $quote, ?CarbonImmutable $atLeastUntil = null): PublicLink
    {
        $lastDay = $quote->valid_until ?? throw new LogicException("The quote [{$quote->id}] was not sent.");
        $timezone = $this->settings->get(RegionalSettings::class)->timezone;

        $expiresAt = CarbonImmutable::parse(substr($lastDay, 0, 10), $timezone)->addDays(self::LINK_DAYS_AFTER_EXPIRY)->endOfDay()->utc();

        return $this->issuePublicLink->handle($quote, Quote::LINK_PURPOSE, $atLeastUntil === null ? $expiresAt : $expiresAt->max($atLeastUntil));
    }

    /**
     * Queues the email. The quote is sent already, so a failure is reported
     * and not thrown: the sender learns it and sends again. Call it after the
     * transaction and after `link()`.
     *
     * @return CustomerMessage|null Null when the email could not be made
     */
    public function handle(Quote $quote, ?User $sender, ?string $note): ?CustomerMessage
    {
        try {
            return $this->sendCustomerMessage->handle(new OutgoingMessage(
                template: self::TEMPLATE,
                subject: $quote,
                contact: $quote->contact,
                context: $quote->deal,
                attachments: $quote->pdf_path === null ? [] : [new MessageAttachment($quote->pdf_path, $this->quotePdf->fileName($quote))],
                sender: $sender,
                note: $note,
            ));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
