<?php

namespace App\Modules\Platform\Listeners;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\SettingsUpdated;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Notifications\BankDetailsChanged;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Emails every active Owner when the bank details printed on invoices change
 * (DES-0002 amendment 2026-12-14, P10).
 *
 * Queued on `notifications` after the settings transaction has committed,
 * so a mail or queue failure never blocks or rolls back the save: failed
 * attempts retry, then land in `failed_jobs` with an error log entry. The
 * job carries ids only; the values are read from the audit entry and masked.
 */
class SendBankDetailsChangedAlert implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * The review link: the payment-terms admin section (DES-0002 "Admin panel" URL pattern, TASK-0021).
     */
    public const string REVIEW_PATH = '/admin/platform/settings/payment-terms';

    /**
     * The audit entry link; the viewer is TASK-0026.
     */
    public const string AUDIT_PATH = '/admin/platform/audit-log';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(private readonly Settings $settings) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    /**
     * Only saves of the payment terms that changed the bank details are queued.
     */
    public function shouldQueue(SettingsUpdated $event): bool
    {
        return $event->group === PaymentTermsSettings::group()
            && in_array('bank_details', $event->changedKeys, true);
    }

    public function handle(SettingsUpdated $event): void
    {
        $owners = User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', fn (Builder $roles): Builder => $roles->where('name', DefaultRole::Owner->value))
            ->get();

        if ($owners->isEmpty()) {
            Log::warning('The bank details changed, but there is no active Owner to tell.', [
                'audit_log_id' => $event->auditLogId,
            ]);

            return;
        }

        $auditLog = $event->auditLogId === null ? null : AuditLog::query()->find($event->auditLogId);

        Notification::send($owners, new BankDetailsChanged(
            brandName: $this->settings->get(BrandSettings::class)->name(),
            changedBy: $this->changedBy($event, $auditLog),
            changedAt: $this->changedAt($auditLog),
            ipAddress: $auditLog?->ip_address,
            changes: $this->changes($auditLog),
            reviewUrl: url(self::REVIEW_PATH),
            auditUrl: $auditLog === null ? null : url(self::AUDIT_PATH.'/'.$auditLog->id),
        ));
    }

    private function changedBy(SettingsUpdated $event, ?AuditLog $auditLog): string
    {
        $user = $event->actorId === null ? null : User::query()->find($event->actorId);

        if ($user !== null) {
            return "{$user->name} ({$user->email})";
        }

        return $event->actorId === null
            ? __('System (upgrade or pack)')
            : ($auditLog->actor_label ?? __('A user who no longer exists'));
    }

    /**
     * The audit entry's time in the install timezone and formats.
     */
    private function changedAt(?AuditLog $auditLog): string
    {
        $regional = $this->settings->get(RegionalSettings::class);
        $time = ($auditLog === null ? now() : $auditLog->occurred_at)->setTimezone($regional->timezone);

        return $time->format($regional->date_format->phpFormat().' '.$regional->time_format->phpFormat()).' ('.$regional->timezone.')';
    }

    /**
     * One line per entry: added, removed or changed, with the label in full
     * and the values masked. Entries are matched by label, compared without
     * case; a label that appears more than once (data saved before labels had
     * to be distinct) is matched by its first, second, ... occurrence, so no
     * entry can hide behind another one with the same label.
     *
     * @return list<string>
     */
    private function changes(?AuditLog $auditLog): array
    {
        $before = $this->bankDetails($auditLog?->diff['before']['bank_details'] ?? []);
        $after = $this->bankDetails($auditLog?->diff['after']['bank_details'] ?? []);
        $lines = [];

        foreach ($after as $key => $entry) {
            $old = $before[$key] ?? null;
            $label = BankDetailsChanged::escape($entry['label']);
            $new = BankDetailsChanged::escape(BankDetailsChanged::mask($entry['value']));

            if ($old === null) {
                $lines[] = __('Added :label: :value', ['label' => $label, 'value' => $new]);
            } elseif ($old['value'] !== $entry['value'] || $old['label'] !== $entry['label']) {
                $lines[] = __('Changed :label: :old to :new', ['label' => $label, 'old' => BankDetailsChanged::escape(BankDetailsChanged::mask($old['value'])), 'new' => $new]);
            }
        }

        foreach (array_diff_key($before, $after) as $entry) {
            $lines[] = __('Removed :label: :value', ['label' => BankDetailsChanged::escape($entry['label']), 'value' => BankDetailsChanged::escape(BankDetailsChanged::mask($entry['value']))]);
        }

        return $lines;
    }

    /**
     * Bank details keyed by lower-case label and occurrence (`iban#1`, `iban#2`).
     *
     * @return array<string, array{label: string, value: string}>
     */
    private function bankDetails(mixed $details): array
    {
        $entries = [];
        $occurrences = [];

        foreach (is_array($details) ? $details : [] as $detail) {
            if (! is_array($detail) || ! is_string($detail['label'] ?? null) || ! is_string($detail['value'] ?? null)) {
                continue;
            }

            $label = mb_strtolower($detail['label']);
            $occurrences[$label] = ($occurrences[$label] ?? 0) + 1;
            $entries["{$label}#{$occurrences[$label]}"] = ['label' => $detail['label'], 'value' => $detail['value']];
        }

        return $entries;
    }
}
