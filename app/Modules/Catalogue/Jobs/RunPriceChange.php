<?php

namespace App\Modules\Catalogue\Jobs;

use App\Models\User;
use App\Modules\Catalogue\Actions\FinishPriceChange;
use App\Modules\Catalogue\Enums\PriceChangeStatus;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Catalogue\Queries\ItemList;
use App\Modules\Catalogue\Queries\PriceChangeItems;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Changes the prices of a bulk price change (DES-0009 "Catalogue", #38) in
 * chunks and queues itself again for the rest, so that no job reaches the
 * worker's time limit.
 *
 * A chunk's new prices, its audit entries and the checkpoint
 * `processed_until_id` are saved in one transaction that holds the change,
 * so a retry, or a second job for the same change, goes on after the last
 * item done. Items added after the start are left alone.
 */
class RunPriceChange implements ShouldQueue
{
    use Queueable;

    /**
     * Items changed in one transaction.
     */
    public const int CHUNK = 500;

    /**
     * Seconds after which a job leaves the rest to the next one, below the
     * 60 seconds a worker gives a job.
     */
    private const int TIME_BUDGET = 30;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(public int $priceChangeId)
    {
        $this->onQueue(QueueName::Imports->value);
        $this->afterCommit();
    }

    public function handle(PriceChangeItems $items, ListRegistry $lists, RecordAudit $recordAudit, FinishPriceChange $finishPriceChange): void
    {
        $change = CataloguePriceChange::query()->with('starter')->find($this->priceChangeId);

        if ($change === null || ! $change->isOpen()) {
            return;
        }

        if (! $this->isAllowed($change->starter, $change->target, $lists)) {
            $finishPriceChange->handle($change, PriceChangeStatus::Failed, __('The user who started the change may no longer change these prices.'));

            return;
        }

        $stopAt = microtime(true) + self::TIME_BUDGET;

        try {
            while ($this->changeNext($change, $items, $recordAudit)) {
                if (microtime(true) >= $stopAt) {
                    self::dispatch($change->id);

                    return;
                }
            }
        } catch (ValidationException) {
            $finishPriceChange->handle($change, PriceChangeStatus::Failed, __('A filter of the list is no longer there, so it is not certain which items were meant.'));

            return;
        }

        $finishPriceChange->handle($change, PriceChangeStatus::Completed);
    }

    /**
     * The last try failed, or the worker gave up on the job.
     */
    public function failed(?Throwable $exception): void
    {
        $change = CataloguePriceChange::query()->find($this->priceChangeId);

        if ($change !== null) {
            app(FinishPriceChange::class)->handle($change, PriceChangeStatus::Failed, __('The change stopped because of a technical problem.'));
        }
    }

    private function isAllowed(User $user, PriceTarget $target, ListRegistry $lists): bool
    {
        return $user->deactivated_at === null
            && $lists->canView($user, ItemList::KEY)
            && $user->can(CatalogueItem::UPDATE_PERMISSION)
            && ($target === PriceTarget::Sell || $user->can(CatalogueItem::VIEW_COST_PERMISSION));
    }

    /**
     * Changes the next items. False when there were none left.
     *
     * @throws ValidationException when a filter of the list is gone
     */
    private function changeNext(CataloguePriceChange $change, PriceChangeItems $items, RecordAudit $recordAudit): bool
    {
        return DB::transaction(function () use ($change, $items, $recordAudit): bool {
            $current = CataloguePriceChange::query()->lockForUpdate()->findOrFail($change->id);

            if (! $current->isOpen()) {
                return false;
            }

            $adjustment = $current->adjustment();
            $ids = $items->query($change->starter, $current->filters, $adjustment)
                ->where('id', '>', $current->processed_until_id)
                ->where('created_at', '<=', $current->created_at)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id');

            if ($ids->isEmpty()) {
                return false;
            }

            $column = $adjustment->target->column();
            $currency = Currency::install();
            $prices = [];
            $entries = [];

            foreach (CatalogueItem::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get() as $item) {
                $price = $adjustment->target === PriceTarget::Sell ? $item->sell_price : $item->cost_price;
                $newPrice = $adjustment->newPrice($price, $currency);

                if ($newPrice === null || ($price !== null && $newPrice->equals($price))) {
                    continue;
                }

                $prices[$item->id] = $newPrice;
                $entries[] = new AuditEntry(
                    event: CatalogueItem::ALIAS.'.updated',
                    subject: $item,
                    subjectLabel: $item->name,
                    before: [$column => $price],
                    after: [$column => $newPrice],
                    context: ['price_change_id' => $current->id],
                    actorId: $current->started_by,
                );
            }

            $this->save($column, $prices, $current->started_by);
            $recordAudit->many($entries);
            $current->update([
                'status' => PriceChangeStatus::Running,
                'started_at' => $current->started_at ?? now(),
                'processed_until_id' => $ids->last(),
                'processed_count' => $current->processed_count + $ids->count(),
                'item_count' => $current->item_count + count($prices),
            ]);

            return true;
        });
    }

    /**
     * Stores every new price with one statement.
     *
     * @param  array<int, Money>  $prices  By item id
     */
    private function save(string $column, array $prices, int $userId): void
    {
        if ($prices === []) {
            return;
        }

        $cases = [];

        foreach ($prices as $id => $price) {
            array_push($cases, $id, $price->storageValue());
        }

        $ids = array_keys($prices);

        DB::update(
            "update catalogue_items set {$column} = case id".str_repeat(' when ? then ?', count($prices)).' end, updated_by = ?, updated_at = ?'
                .' where id in ('.implode(', ', array_fill(0, count($ids), '?')).')',
            [...$cases, $userId, now()->toDateTimeString(), ...$ids],
        );
    }
}
