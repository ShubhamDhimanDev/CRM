<?php

namespace App\Modules\Automation\Listeners;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Events\AutomationRuleFailed;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Queries\PermissionHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Alerts the people who can fix a rule when one of its steps failed for
 * good (DES-0008 amendment 2026-12-17, DES-0001 "Automation sends its own
 * failure alert"): notification type `automation.rule_failed`.
 *
 * Queued on `automation` after commit. Recipients are the active holders
 * of `automation.rule.update` (Owners included). There is no subject:
 * recipients are chosen by permission. The text names the rule, the step,
 * its action and the record, never the exception message, which can hold
 * SQL and values and stays in the run log. The idempotency key
 * `rule:{rule id}:{UTC hour of the failed run}` sends at most one alert per
 * rule per UTC clock hour; every failure is still in the run log. Nothing
 * is sent when the rule no longer exists.
 */
class NotifyRuleFailed implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Automation registers.
     */
    public const string TYPE = 'automation.rule_failed';

    /**
     * Who receives the alert: those who may change the rule.
     */
    public const string PERMISSION = 'automation.rule.update';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly RecordTypeRegistry $recordTypes,
        private readonly AutomationRegistry $registry,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Automation->value;
    }

    public function handle(AutomationRuleFailed $event): void
    {
        $rule = AutomationRule::query()->find($event->ruleId);

        if ($rule === null) {
            return;
        }

        $run = AutomationRun::query()->find($event->runId);
        $failedAt = $run === null ? CarbonImmutable::now('UTC') : $run->ran_at->utc();

        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(self::PERMISSION),
            new NotificationData(
                title: __('Automation rule failed: :rule', ['rule' => $rule->name]),
                body: $this->body($run),
                url: route('automation.rules.index', absolute: false),
            ),
            "rule:{$rule->id}:{$failedAt->format('YmdH')}",
        );
    }

    /**
     * The step, its action and the record, without the error itself.
     */
    private function body(?AutomationRun $run): string
    {
        if ($run === null) {
            return __('A step failed after its last try. The run log has the details.');
        }

        $replace = ['step' => $run->step, 'action' => $this->registry->action($run->action)?->label() ?? $run->action];

        if ($run->subject_type === null) {
            return __('Step ":step" (:action) failed after its last try. The run log has the details.', $replace);
        }

        return __('Step ":step" (:action) failed for :record #:id after its last try. The run log has the details.', [
            ...$replace,
            'record' => $this->recordTypes->get($run->subject_type)->label ?? $run->subject_type,
            'id' => (string) $run->subject_id,
        ]);
    }
}
