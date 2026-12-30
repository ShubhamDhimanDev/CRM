<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\EmailCampaignData;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\CampaignAudience;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes the draft of a campaign (DES-0033, #56). Nothing is
 * sent. Audited through `RecordsAudit`. The caller authorises
 * `communications.campaign.send`.
 */
class SaveEmailCampaign
{
    public const int NAME_MAX = 100;

    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MessageTemplateRules $texts,
        private readonly CampaignAudience $audience,
    ) {}

    /**
     * @throws ValidationException keyed like the form, or `campaign` when it is no draft any more
     */
    public function handle(User $actor, ?EmailCampaign $campaign, EmailCampaignData $data): EmailCampaign
    {
        $name = trim($data->name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        $template = $this->templates->get(EmailCampaign::TEMPLATE);
        $channel = $campaign === null ? $data->channel : $campaign->channel;
        $values = [
            'name' => $name,
            'subject' => (string) $this->texts->subject($template, $channel, $data->subject),
            'body' => $this->texts->body($template, $channel, $data->body),
            'filters' => $this->audience->stored($this->audience->resolve($actor, $data->filters)),
        ];

        return DB::transaction(function () use ($actor, $campaign, $channel, $values): EmailCampaign {
            if ($campaign === null) {
                return EmailCampaign::query()->create([...$values, 'channel' => $channel, 'status' => CampaignStatus::Draft, 'created_by' => $actor->id]);
            }

            $campaign = self::locked($campaign, CampaignStatus::Draft);
            $campaign->update($values);

            return $campaign;
        });
    }

    /**
     * The campaign, locked, in one of the states the change is for.
     *
     * @throws ValidationException keyed `campaign`
     */
    public static function locked(EmailCampaign $campaign, CampaignStatus ...$statuses): EmailCampaign
    {
        $campaign = EmailCampaign::query()->lockForUpdate()->findOrFail($campaign->id);

        if (! in_array($campaign->status, $statuses, true)) {
            throw ValidationException::withMessages(['campaign' => __('This campaign is :status now. Reload the page.', ['status' => mb_strtolower(__($campaign->status->label()))])]);
        }

        return $campaign;
    }
}
