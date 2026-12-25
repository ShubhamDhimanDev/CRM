<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Pipelines\Actions\AdvanceDealToPurpose;
use App\Modules\Pipelines\Actions\SetDealValue;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Quotes\Data\QuoteAcceptance;
use App\Modules\Quotes\Enums\QuoteState;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Events\QuoteAccepted;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Queries\QuoteStates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The customer accepts a sent quote through its link (DES-0009 "Quotes",
 * #42). The deal's other drafts and sent quotes are replaced, and an open
 * deal takes the value of the quote and moves on. A customer may also accept
 * after the deal was closed, as long as the quote is valid; the alert tells
 * the staff. The caller checked that the request came through the link.
 *
 * The deal is locked first. So of two quotes accepted at the same moment only
 * one is; the other was replaced by then.
 */
class AcceptQuote
{
    /**
     * The stage purpose the deal moves to.
     */
    public const string STAGE_PURPOSE = 'quotes.quote_accepted';

    public const int NAME_MAX = 255;

    private const int USER_AGENT_MAX = 255;

    public function __construct(
        private readonly QuoteStates $states,
        private readonly SupersedeQuote $supersedeQuote,
        private readonly SetDealValue $setDealValue,
        private readonly AdvanceDealToPurpose $advanceDealToPurpose,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly QuoteTimeline $timeline,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @return Quote The accepted quote; accepting it again changes nothing
     *
     * @throws ValidationException keyed `name` or `quote`
     */
    public function handle(Quote $quote, QuoteAcceptance $acceptance): Quote
    {
        $name = trim($acceptance->name);
        Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:'.self::NAME_MAX]])->validate();

        return DB::transaction(function () use ($quote, $acceptance, $name): Quote {
            $deal = Deal::query()->lockForUpdate()->find($quote->deal_id);
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $state = $this->states->of($quote);

            if ($state === QuoteState::Accepted) {
                return $quote;
            }

            if ($deal === null || $state !== QuoteState::Sent) {
                throw ValidationException::withMessages(['quote' => __('This quote can no longer be accepted. Please contact us for a new one.')]);
            }

            $quote->fill([
                'status' => QuoteStatus::Accepted,
                'accepted_at' => now(),
                'accepted_name' => $name,
                'accepted_ip' => $acceptance->ipAddress,
                'accepted_user_agent' => $acceptance->userAgent === null ? null : mb_substr(mb_scrub($acceptance->userAgent), 0, self::USER_AGENT_MAX),
            ])->save();

            $this->cancelScheduledActions->handle($quote);
            $this->timeline->accepted($quote);
            $this->supersedeOthers($quote);
            $this->setDealValue->handle($deal, $quote->dealValue());
            $this->advanceDealToPurpose->handle($deal, self::STAGE_PURPOSE);

            $this->recordAudit->handle(new AuditEntry(
                event: 'quotes.quote.accepted',
                subject: $quote,
                after: ['accepted_name' => $name, 'total' => $quote->total->storageValue()],
                actorType: ActorType::Customer,
                actorLabel: $name,
            ));

            DB::afterCommit(fn () => QuoteAccepted::dispatch($quote->id));

            return $quote;
        }, attempts: 3);
    }

    private function supersedeOthers(Quote $accepted): void
    {
        $others = Quote::query()
            ->where('deal_id', $accepted->deal_id)
            ->whereKeyNot($accepted->id)
            ->whereIn('status', [QuoteStatus::Draft, QuoteStatus::Sent])
            ->orderBy('id')
            ->pluck('id');

        foreach ($others as $id) {
            $this->supersedeQuote->handle($id, $accepted, null);
        }
    }
}
