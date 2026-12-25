<?php

namespace App\Modules\Pipelines\Listeners;

use App\Models\User;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Queries\RoleHolders;
use App\Modules\Platform\Queries\TeamManagers;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the managers of the deal's team and accounts that a deal was won,
 * with its value (DES-0008 "Staff notifications", #34): notification type
 * `pipelines.deal_won`. An install that has none of these tells its Owners.
 * Who won the deal is not told.
 */
class NotifyDealWon implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Pipelines registers.
     */
    public const string TYPE = 'pipelines.deal_won';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly TeamManagers $teamManagers,
        private readonly RoleHolders $roleHolders,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(DealWon $event): void
    {
        $deal = Deal::query()->with('contact')->find($event->dealId);

        if ($deal === null || $deal->status !== DealStatus::Won || $deal->value === null) {
            return;
        }

        $winner = $event->actorId === null ? null : User::query()->find($event->actorId);
        $facts = [
            'contact' => $deal->contact->display_name,
            'value' => $this->moneyFormatter->format($deal->value),
        ];

        $this->notifyUsers->handle(
            self::TYPE,
            array_filter($this->recipients($deal), fn (User $user): bool => $user->id !== $event->actorId),
            new NotificationData(
                title: __('Won: :deal', ['deal' => $deal->title]),
                body: $winner === null
                    ? __(':contact, :value.', $facts)
                    : __(':contact, :value. Won by :name.', [...$facts, 'name' => $winner->name]),
                url: route('deals.show', $deal, absolute: false),
                subject: $deal,
            ),
            "deal:{$deal->id}",
        );
    }

    /**
     * @return list<User>
     */
    private function recipients(Deal $deal): array
    {
        $recipients = array_values(array_filter(
            [...$this->teamManagers->of($deal->team_id), ...$this->roleHolders->activeUsersWith(DefaultRole::Accounts)],
            fn (User $user): bool => $user->can('view', $deal),
        ));

        return $recipients === [] ? array_values($this->roleHolders->activeUsersWith(DefaultRole::Owner)->all()) : $recipients;
    }
}
