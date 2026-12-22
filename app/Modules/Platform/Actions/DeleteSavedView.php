<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\SavedView;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a saved view (DES-0005 "Saved views"); a shared one is audited
 * (`platform.saved_view.deleted` with its name and list). The caller
 * authorises: the owner for a personal view, `platform.saved_view.share`
 * for a shared one.
 */
class DeleteSavedView
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function handle(User $actor, SavedView $view): void
    {
        DB::transaction(function () use ($actor, $view): void {
            $view->delete();

            if ($view->isShared()) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'platform.saved_view.deleted',
                    subject: $view,
                    subjectLabel: $view->name,
                    before: ['list_key' => $view->list_key, 'name' => $view->name],
                    actorId: $actor->id,
                ));
            }
        });
    }
}
