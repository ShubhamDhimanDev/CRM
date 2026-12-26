<?php

namespace App\Modules\Quotes\Access;

use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RevokePublicLinks;
use App\Modules\Platform\Data\RecordIds;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use Illuminate\Database\Eloquent\Collection;

/**
 * Empties the quotes nobody accepted and deletes their PDFs (DES-0013). An
 * accepted quote stays as it was agreed, without the address and browser of
 * the acceptance. Every link to a quote stops working.
 */
class QuotesOfErasedContact implements ContactErasureParticipant
{
    private const array ACCEPTANCE = ['accepted_ip', 'accepted_user_agent'];

    public function __construct(private readonly RevokePublicLinks $revokePublicLinks) {}

    public function label(): string
    {
        return __('Quotes that were not accepted');
    }

    public function count(Contact $contact): int
    {
        return Quote::query()->where('contact_id', $contact->id)->whereNull('accepted_at')->count();
    }

    /**
     * None: a quote that waits for an answer belongs to an open deal.
     */
    public function refusals(Contact $contact): array
    {
        return [];
    }

    public function kept(Contact $contact): array
    {
        return array_values(Quote::query()
            ->where('contact_id', $contact->id)
            ->whereNotNull('accepted_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Quote $quote): RecordLink => new RecordLink(
                __('Accepted quote'),
                $quote,
                $quote->number,
                route('quotes.show', $quote, absolute: false),
            ))
            ->all());
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $quotes = Quote::query()->where('contact_id', $contact->id)->lockForUpdate()->get(['id', 'status', 'accepted_at', 'pdf_path']);

        foreach ($quotes as $quote) {
            $this->revokePublicLinks->handle($quote);
        }

        [$accepted, $others] = $quotes->partition(fn (Quote $quote): bool => $quote->accepted_at !== null);
        $acceptedIds = $this->ids($accepted);
        $otherIds = $this->ids($others);

        Quote::query()->whereKey($acceptedIds)->toBase()->update(array_fill_keys(self::ACCEPTANCE, null));
        QuoteLine::query()->whereIn('quote_id', $otherIds)->toBase()->delete();
        Quote::query()->whereKey($otherIds)->toBase()->update([
            ...array_fill_keys(['title', 'intro', 'terms', 'pdf_path', 'accepted_name', ...self::ACCEPTANCE], null),
            'updated_at' => now(),
        ]);
        Quote::query()->whereKey($otherIds)->whereIn('status', [QuoteStatus::Draft, QuoteStatus::Sent])->toBase()->update([
            'status' => QuoteStatus::Cancelled->value,
            'cancelled_at' => now(),
        ]);

        return new ErasedRecords(
            erased: (new RecordIds)->add(Quote::ALIAS, $otherIds),
            kept: (new RecordIds)->add(Quote::ALIAS, $acceptedIds),
            keptAttributes: self::ACCEPTANCE,
            files: array_values(array_filter($others->map(fn (Quote $quote): ?string => $quote->pdf_path)->all())),
        );
    }

    /**
     * @param  Collection<int, Quote>  $quotes
     * @return list<int>
     */
    private function ids(Collection $quotes): array
    {
        return array_values($quotes->map(fn (Quote $quote): int => $quote->id)->all());
    }
}
