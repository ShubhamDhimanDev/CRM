<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Enums\SavedViewVisibility;
use App\Modules\Platform\Models\SavedView;
use Illuminate\Support\Facades\DB;

/**
 * Saves a list state as a view (DES-0005 "Saved views"). A shared view goes
 * after the list's other shared views and is audited
 * (`platform.saved_view.created`); a personal one is not.
 *
 * The caller authorises: the user can view the list, and a shared view
 * needs `platform.saved_view.share`. The state was read by
 * `ListQuery::resolve()`, so it names only keys the list has. A pack seeds
 * shared views with a key and without an actor (DES-0006).
 */
class CreateSavedView
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user saving the view, who owns it; null for a shared view of a pack
     * @param  string|null  $key  Only for a view of a pack
     */
    public function handle(?User $actor, string $listKey, string $name, SavedViewVisibility $visibility, ListState $state, ?string $key = null): SavedView
    {
        return DB::transaction(function () use ($actor, $listKey, $name, $visibility, $state, $key): SavedView {
            $isShared = $visibility === SavedViewVisibility::Shared;
            $parts = $state->toArray();

            $view = SavedView::query()->create([
                'list_key' => $listKey,
                'key' => $key,
                'name' => trim($name),
                'visibility' => $visibility,
                'owner_id' => $actor?->id,
                'filters' => $parts['filters'],
                'columns' => $parts['columns'],
                'sort' => $parts['sort'],
                'position' => $isShared ? $this->nextSharedPosition($listKey) : 0,
            ]);

            if ($isShared) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'platform.saved_view.created',
                    subject: $view,
                    subjectLabel: $view->name,
                    after: ['list_key' => $listKey, 'name' => $view->name, ...$parts],
                    actorId: $actor?->id,
                ));
            }

            return $view;
        });
    }

    private function nextSharedPosition(string $listKey): int
    {
        $last = SavedView::query()
            ->where('list_key', $listKey)
            ->where('visibility', SavedViewVisibility::Shared)
            ->lockForUpdate()
            ->max('position');

        return is_numeric($last) ? (int) $last + 1 : 0;
    }
}
