<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Leads\Queries\LeadManagers;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;

/**
 * Tells the managers about a promising lead (DES-0021 "Alert", #25), once per
 * deal: notification type `leads.high_score`. Whoever typed the lead in knows
 * already, and an import sends nothing: a file has up to 50,000 rows.
 */
class AlertHighScore
{
    /**
     * The notification type Leads registers.
     */
    public const string TYPE = 'leads.high_score';

    public function __construct(
        private readonly Settings $settings,
        private readonly LeadManagers $leadManagers,
        private readonly NotifyUsers $notifyUsers,
    ) {}

    public function handle(int $dealId): void
    {
        $deal = Deal::query()->with('contact')->find($dealId);
        $score = LeadScore::query()->where('deal_id', $dealId)->first();
        $band = $score === null ? null : $this->settings->get(LeadScoringSettings::class)->band($score->band);

        if ($deal === null || $deal->status !== DealStatus::Open || $score === null || $band === null || ! $band->alertsManagers || $this->isImported($deal)) {
            return;
        }

        // One update decides, so two changes at once cannot both tell them.
        if (LeadScore::query()->whereKey($score->id)->whereNull('alerted_at')->update(['alerted_at' => now()]) === 0) {
            return;
        }

        $managers = array_values(array_filter(
            $this->leadManagers->of($deal),
            fn (User $manager): bool => $manager->id !== $deal->created_by,
        ));

        $this->notifyUsers->handle(
            self::TYPE,
            $managers,
            new NotificationData(
                title: __(':band lead: :contact', ['band' => $band->label, 'contact' => $deal->contact->display_name]),
                body: __('Score :score of 100. :reasons', [
                    'score' => $score->score,
                    'reasons' => implode(', ', array_column(array_filter($score->reasons, fn (array $reason): bool => $reason['points'] > 0), 'label')),
                ]),
                url: route('deals.show', $deal, absolute: false),
                subject: $deal,
            ),
            "deal:{$deal->id}",
        );
    }

    private function isImported(Deal $deal): bool
    {
        return LeadAttribution::query()->with('source')->where('deal_id', $deal->id)->first()?->source->type === SourceType::Import;
    }
}
