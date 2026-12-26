<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Leads\Data\Settings\LeadEscalationSettings;
use App\Modules\Leads\Listeners\NotifyNewLeadOwner;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Queries\RoleHolders;
use App\Modules\Platform\Queries\TeamManagers;
use Illuminate\Support\Facades\DB;

/**
 * Escalates a lead nobody contacted in time (DES-0007 "First response", #26),
 * once per deal: the managers of its team are told (the Owners when there are
 * none) and, with `leads.escalation.reassign`, the assignment rules choose
 * somebody else, who is told as well.
 */
class EscalateLead
{
    /**
     * The notification type and the timeline entry Leads registers.
     */
    public const string TYPE = 'leads.response_escalated';

    public function __construct(
        private readonly Settings $settings,
        private readonly AssignLead $assignLead,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly NotifyUsers $notifyUsers,
        private readonly TeamManagers $teamManagers,
        private readonly RoleHolders $roleHolders,
    ) {}

    /**
     * Whether the lead still waits for its first contact. A lead its owner
     * typed in is not escalated: they are at work on it.
     */
    public function isDue(Deal $deal): bool
    {
        return $this->settings->get(LeadEscalationSettings::class)->enabled
            && $deal->status === DealStatus::Open
            && $deal->first_contacted_at === null
            && ($deal->owner_id === null || $deal->owner_id !== $deal->created_by)
            && LeadAttribution::query()->where('deal_id', $deal->id)->whereNull('escalated_at')->exists();
    }

    public function handle(Deal $deal): void
    {
        DB::transaction(function () use ($deal): void {
            // A call that is being logged has the lock, so it counts here.
            $deal = Deal::query()->lockForUpdate()->find($deal->id);

            if ($deal === null || ! $this->isDue($deal)) {
                return;
            }

            LeadAttribution::query()->where('deal_id', $deal->id)->update(['escalated_at' => now()]);

            $settings = $this->settings->get(LeadEscalationSettings::class);
            $managers = $this->managers($deal);
            $lateOwner = $deal->owner;

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::TYPE,
                subject: $deal,
                summary: __('Not contacted within :minutes minutes', ['minutes' => $settings->minutes]),
                context: $deal,
                contactId: $deal->contact_id,
            ));

            if ($settings->reassign) {
                $deal = $this->assignLead->handle($deal, $deal->owner_id);
            }

            $newOwner = $deal->owner_id === null || $deal->owner_id === $lateOwner?->id ? null : User::query()->find($deal->owner_id);

            $this->tellManagers($deal, $managers, $lateOwner, $newOwner, $settings->minutes);
            $this->tellNewOwner($deal, $newOwner);
        });
    }

    /**
     * Who is responsible for the team the lead was with. The late owner knows
     * already, also when they manage the team themself.
     *
     * @return list<User>
     */
    private function managers(Deal $deal): array
    {
        $managers = array_values(array_filter(
            $this->teamManagers->of($deal->team_id)->all(),
            fn (User $user): bool => $user->id !== $deal->owner_id && $user->can('view', $deal),
        ));

        return $managers === [] ? array_values($this->roleHolders->activeUsersWith(DefaultRole::Owner)->all()) : $managers;
    }

    /**
     * @param  list<User>  $managers
     */
    private function tellManagers(Deal $deal, array $managers, ?User $lateOwner, ?User $newOwner, int $minutes): void
    {
        $body = [$lateOwner === null
            ? __('Nobody is responsible for this lead, and nobody contacted the customer within :minutes minutes.', ['minutes' => $minutes])
            : __(':name did not contact the customer within :minutes minutes.', ['name' => $lateOwner->name, 'minutes' => $minutes])];

        if ($newOwner !== null) {
            $body[] = __('The lead now belongs to :name.', ['name' => $newOwner->name]);
        }

        $this->notifyUsers->handle(
            self::TYPE,
            $managers,
            new NotificationData(
                title: __('Lead not contacted: :contact', ['contact' => $deal->contact->display_name]),
                body: implode(' ', $body),
                url: route('deals.show', $deal, absolute: false),
                subject: $deal,
            ),
            "deal:{$deal->id}",
        );
    }

    private function tellNewOwner(Deal $deal, ?User $newOwner): void
    {
        if ($newOwner === null) {
            return;
        }

        $this->notifyUsers->handle(
            NotifyNewLeadOwner::TYPE,
            [$newOwner],
            new NotificationData(
                title: __('New lead: :contact', ['contact' => $deal->contact->display_name]),
                body: __('Nobody has contacted this customer yet. The lead was passed on to you.'),
                url: route('deals.show', $deal, absolute: false),
                subject: $deal,
            ),
            "deal:{$deal->id}:passed-on",
        );
    }
}
