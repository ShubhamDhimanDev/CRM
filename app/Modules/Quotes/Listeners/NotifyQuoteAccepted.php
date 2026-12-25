<?php

namespace App\Modules\Quotes\Listeners;

use App\Models\User;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Queries\PermissionHolders;
use App\Modules\Platform\Queries\TeamManagers;
use App\Modules\Quotes\Events\QuoteAccepted;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the deal's owner and the managers of its team that the customer
 * accepted a quote (DES-0008 "Staff notifications", #42): notification type
 * `quotes.quote_accepted`. When there is nobody of these, everyone who may
 * send the quote hears of it, so that no acceptance goes unnoticed.
 */
class NotifyQuoteAccepted implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Quotes registers.
     */
    public const string TYPE = 'quotes.quote_accepted';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly TeamManagers $teamManagers,
        private readonly PermissionHolders $permissionHolders,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(QuoteAccepted $event): void
    {
        $quote = Quote::query()->with(['deal', 'owner'])->find($event->quoteId);

        if ($quote === null) {
            return;
        }

        $body = __(':name accepted the quote for :deal, :total.', [
            'name' => (string) $quote->accepted_name,
            'deal' => $quote->deal->title,
            'total' => $this->moneyFormatter->format($quote->total),
        ]);

        if ($quote->deal->status !== DealStatus::Open) {
            $body .= ' '.__('The deal was already closed.');
        }

        $data = new NotificationData(
            title: __('Quote :number accepted', ['number' => $quote->number]),
            body: $body,
            url: route('quotes.show', $quote, absolute: false),
            subject: $quote,
        );

        $this->notifyUsers->handle(self::TYPE, $this->recipients($quote), $data, "quote:{$quote->id}");
    }

    /**
     * @return list<User>
     */
    private function recipients(Quote $quote): array
    {
        $recipients = array_values($this->teamManagers->of($quote->team_id)->all());

        if ($quote->owner !== null && $quote->owner->deactivated_at === null) {
            array_unshift($recipients, $quote->owner);
        }

        $recipients = array_values(array_filter($recipients, fn (User $user): bool => $user->can('view', $quote)));

        return $recipients === [] ? array_values($this->permissionHolders->activeUsersWith(Quote::SEND_PERMISSION)->all()) : $recipients;
    }
}
