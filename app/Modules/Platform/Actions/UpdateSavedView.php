<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Models\SavedView;
use Illuminate\Support\Facades\DB;

/**
 * Renames a saved view and/or saves a new list state into it (DES-0005
 * "Saved views"). Saving the state drops the stale keys the view still
 * stored. A change to a shared view is audited
 * (`platform.saved_view.updated`, changed parts only); a view that does not
 * change records nothing. A view's visibility does not change: a personal
 * state is shared by saving it as a new shared view.
 *
 * The caller authorises: the owner for a personal view,
 * `platform.saved_view.share` for a shared one.
 */
class UpdateSavedView
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  string|null  $name  Null keeps the name
     * @param  ListState|null  $state  Null keeps the saved state
     */
    public function handle(User $actor, SavedView $view, ?string $name = null, ?ListState $state = null): SavedView
    {
        return DB::transaction(function () use ($actor, $view, $name, $state): SavedView {
            $view = SavedView::query()->lockForUpdate()->findOrFail($view->id);

            if ($name !== null) {
                $view->name = trim($name);
            }

            if ($state !== null) {
                $parts = $state->toArray();
                $view->fill(['filters' => $parts['filters'], 'columns' => $parts['columns'], 'sort' => $parts['sort']]);
            }

            if (! $view->isDirty()) {
                return $view;
            }

            $changed = array_keys($view->getDirty());
            $before = array_intersect_key(['name' => $view->getOriginal('name'), 'filters' => $view->getOriginal('filters'), 'columns' => $view->getOriginal('columns'), 'sort' => $view->getOriginal('sort')], array_flip($changed));

            $view->save();

            if ($view->isShared()) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'platform.saved_view.updated',
                    subject: $view,
                    subjectLabel: $view->name,
                    before: $before,
                    after: array_intersect_key(['name' => $view->name, 'filters' => $view->filters, 'columns' => $view->columns, 'sort' => $view->sort], array_flip($changed)),
                    actorId: $actor->id,
                ));
            }

            return $view;
        });
    }
}
