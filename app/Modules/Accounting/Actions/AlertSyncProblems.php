<?php

namespace App\Modules\Accounting\Actions;

use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Queries\PermissionHolders;

/**
 * Tells the people who look after the sync that invoices got a problem: once
 * for all of a run, because a wrong setting stops every invoice.
 */
class AlertSyncProblems
{
    /**
     * The notification type Accounting registers.
     */
    public const string TYPE = 'accounting.sync_problem';

    /**
     * The ability to change the sync, to start it, and to hear of problems.
     */
    public const string PERMISSION = 'accounting.sync.manage';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
    ) {}

    /**
     * @param  list<AccountingInvoice>  $problems  Those that had no such problem before
     */
    public function handle(AccountingSystem $system, array $problems): void
    {
        if ($problems === []) {
            return;
        }

        $count = count($problems);
        $first = $problems[0];

        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(self::PERMISSION),
            new NotificationData(
                title: $count === 1
                    ? __('Invoice :number has a problem in :system', ['number' => (string) $first->invoice->number, 'system' => $system->label()])
                    : __(':count invoices have a problem in :system', ['count' => (string) $count, 'system' => $system->label()]),
                body: $first->message,
                url: $count === 1
                    ? route('invoices.show', $first->invoice_id, absolute: false)
                    : route('admin.settings.edit', ['module' => 'accounting', 'section' => 'sync'], absolute: false),
                subject: $count === 1 ? $first->invoice : null,
            ),
        );
    }
}
