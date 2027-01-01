<?php

namespace App\Modules\Ai\Actions;

use App\Models\User;
use App\Modules\Ai\Contracts\TextModelFailed;
use App\Modules\Ai\Models\DealSummary;
use App\Modules\Ai\Queries\AiHelp;
use App\Modules\Ai\Queries\DealMaterial;
use App\Modules\Ai\Queries\SummaryOfDeal;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Writes the summary of a deal, in place of the last one (DES-0045). The
 * caller checks that the user may view the deal.
 */
class SummariseDeal
{
    /**
     * Longer than the service may take.
     */
    private const int LOCK_SECONDS = 90;

    public function __construct(
        private readonly AiHelp $help,
        private readonly DealMaterial $dealMaterial,
        private readonly SummaryOfDeal $summaryOfDeal,
        private readonly WritingRules $rules,
        private readonly EnsureContactNotErased $ensureContactNotErased,
        private readonly Settings $settings,
    ) {}

    /**
     * @throws TextModelFailed
     */
    public function handle(User $user, Deal $deal): DealSummary
    {
        $service = $this->help->forSummaries($user) ?? throw new TextModelFailed(__('AI summaries are switched off or not connected.'));
        $includesChats = $this->summaryOfDeal->readsChats($deal, $user);
        $lock = Cache::lock("ai:deal-summary:{$deal->id}:".($includesChats ? 'chats' : 'plain'), self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new TextModelFailed(__('A summary of this deal is being written. Look again in a minute.'));
        }

        try {
            $readAt = CarbonImmutable::now()->startOfSecond();
            $material = $this->dealMaterial->handle($deal, $includesChats);
            $text = $service->write($this->instructions(), $material->text);

            return DB::transaction(function () use ($user, $deal, $includesChats, $material, $text, $readAt): DealSummary {
                $this->ensureContactNotErased->handle(Deal::withTrashed()->findOrFail($deal->id)->contact_id);

                return DealSummary::query()->updateOrCreate(['deal_id' => $deal->id, 'includes_chats' => $includesChats], [
                    'text' => $text,
                    'email_thread_ids' => $material->emailThreadIds,
                    'written_for' => $user->id,
                    'written_at' => $readAt,
                ]);
            });
        } finally {
            $lock->release();
        }
    }

    private function instructions(): string
    {
        $locale = $this->settings->get(RegionalSettings::class)->locale;

        return implode("\n\n", [
            'You help the staff of a business with their CRM. You get one deal with its history: notes, calls, emails, messages and changes. Sum it up for a colleague who has never seen it and is about to contact the customer.',
            implode("\n", [
                'Write in this form:',
                'One or two sentences on who the customer is, what they want and where it stands.',
                'An empty line, then up to six short lines that start with "- ": what was agreed or promised, prices and dates that were named, open questions, and anything the customer was unhappy about. Leave out what does not matter for the next contact.',
                'An empty line, then one line that starts with "Next step:" and names the most useful thing to do now.',
            ]),
            "Write in the language of the locale {$locale}. Say when something is unclear or contradictory instead of deciding it. When there is little in the history, write less.",
            $this->rules->text(),
        ]);
    }
}
