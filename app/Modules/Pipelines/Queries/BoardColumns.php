<?php

namespace App\Modules\Pipelines\Queries;

use App\Models\User;
use App\Modules\Pipelines\Data\Settings\PipelineBoardSettings;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A pipeline's board for one user (DES-0007 "Board", K20): a column per
 * active stage with the number and total value of the deals the user sees,
 * and its first cards, the latest to enter the stage first. Won and lost
 * columns hold only deals closed in the last
 * `pipelines.board.closed_days_shown` days.
 *
 * @phpstan-type BoardCard array{id: int, title: string, priority: string, value: string|null, contact: string, owner: array{id: int, name: string}|null, stageEnteredAt: string, canMove: bool}
 */
class BoardColumns
{
    public const int CARDS_PER_PAGE = 25;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return list<array{id: int, name: string, type: string, count: int, value: string, cards: list<BoardCard>, nextCursor: string|null}>
     */
    public function columns(User $user, Pipeline $pipeline): array
    {
        $stages = PipelineStage::query()
            ->where('pipeline_id', $pipeline->id)
            ->whereNull('archived_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $totals = $this->totals($user, $stages);
        $pages = [];
        $deals = new Collection;

        foreach ($stages as $stage) {
            $pages[$stage->id] = $this->page($user, $stage, null);
            $deals->push(...$pages[$stage->id]->items());
        }

        $this->loadCardRelations($deals);
        $columns = [];

        foreach ($stages as $stage) {
            $page = $pages[$stage->id];
            $columns[] = [
                'id' => $stage->id,
                'name' => $stage->name,
                'type' => $stage->type->value,
                'count' => $totals[$stage->id]['count'] ?? 0,
                'value' => $totals[$stage->id]['value'] ?? Money::zero()->storageValue(),
                'cards' => $this->cards($user, $page),
                'nextCursor' => $page->nextCursor()?->encode(),
            ];
        }

        return $columns;
    }

    /**
     * One column's next cards.
     *
     * @return array{cards: list<BoardCard>, nextCursor: string|null}
     */
    public function more(User $user, PipelineStage $stage, ?string $cursor): array
    {
        $page = $this->page($user, $stage, $cursor);
        $this->loadCardRelations(new Collection($page->items()));

        return ['cards' => $this->cards($user, $page), 'nextCursor' => $page->nextCursor()?->encode()];
    }

    public function closedDaysShown(): int
    {
        return $this->settings->get(PipelineBoardSettings::class)->closed_days_shown;
    }

    /**
     * Counts and sums of every column in one query.
     *
     * @param  Collection<int, PipelineStage>  $stages
     * @return array<int, array{count: int, value: string}>
     */
    private function totals(User $user, Collection $stages): array
    {
        $open = $stages->where('type', StageType::Open)->modelKeys();
        $closed = $stages->where('type', '!==', StageType::Open)->modelKeys();

        $rows = Deal::query()
            ->visibleTo($user, Deal::VIEW_PERMISSION)
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('stage_id', $open)
                ->orWhere(fn (Builder $recent): Builder => $recent
                    ->whereIn('stage_id', $closed)
                    ->where('stage_entered_at', '>=', $this->closedSince())))
            ->toBase()
            ->selectRaw('stage_id, count(*) as deal_count, sum(value) as value_sum')
            ->groupBy('stage_id')
            ->get();
        $totals = [];

        foreach ($rows as $row) {
            // SQLite sums decimals as floats; MySQL returns the exact decimal string.
            $sum = is_float($row->value_sum) ? sprintf('%.4F', $row->value_sum) : ($row->value_sum ?? 0);
            $totals[(int) $row->stage_id] = ['count' => (int) $row->deal_count, 'value' => Money::of($sum)->storageValue()];
        }

        return $totals;
    }

    /**
     * @return CursorPaginator<int, Deal>
     */
    private function page(User $user, PipelineStage $stage, ?string $cursor): CursorPaginator
    {
        return Deal::query()
            ->visibleTo($user, Deal::VIEW_PERMISSION)
            ->where('stage_id', $stage->id)
            ->when($stage->type !== StageType::Open, fn (Builder $query): Builder => $query->where('stage_entered_at', '>=', $this->closedSince()))
            ->orderByDesc('stage_entered_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::CARDS_PER_PAGE, ['*'], 'cursor', $cursor);
    }

    private function closedSince(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($this->closedDaysShown());
    }

    /**
     * @param  Collection<int, Deal>  $deals
     */
    private function loadCardRelations(Collection $deals): void
    {
        $deals->load(['contact:id,display_name', 'owner:id,name']);
    }

    /**
     * @param  CursorPaginator<int, Deal>  $page
     * @return list<BoardCard>
     */
    private function cards(User $user, CursorPaginator $page): array
    {
        $cards = [];

        foreach ($page->items() as $deal) {
            $cards[] = [
                'id' => $deal->id,
                'title' => $deal->title,
                'priority' => $deal->priority->value,
                'value' => $deal->value?->storageValue(),
                'contact' => $deal->contact->display_name,
                'owner' => $deal->owner === null ? null : ['id' => $deal->owner->id, 'name' => $deal->owner->name],
                'stageEnteredAt' => $deal->stage_entered_at->toIso8601String(),
                'canMove' => $user->can('update', $deal),
            ];
        }

        return $cards;
    }
}
