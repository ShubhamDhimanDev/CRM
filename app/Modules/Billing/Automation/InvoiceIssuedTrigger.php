<?php

namespace App\Modules\Billing\Automation;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "an invoice was issued" (DES-0008 "Triggers"); its subject
 * is the invoice, and steps can be timed from the day it is due.
 */
class InvoiceIssuedTrigger implements Trigger
{
    public const string DUE_ON = 'invoice.due_on';

    public function key(): string
    {
        return 'billing.invoice_issued';
    }

    public function label(): string
    {
        return __('An invoice is issued');
    }

    public function module(): string
    {
        return BillingModule::key();
    }

    public function event(): string
    {
        return InvoiceIssued::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof InvoiceIssued ? Invoice::query()->find($event->invoiceId) : null;
    }

    public function anchors(): array
    {
        return [self::DUE_ON];
    }

    public function anchorLabel(string $anchor): string
    {
        return $anchor === self::DUE_ON ? __('the due date') : $anchor;
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        if ($anchor !== self::DUE_ON || ! $subject instanceof Invoice || $subject->due_date === null) {
            return null;
        }

        return app(Clock::class)->startOfLocalDay(substr($subject->due_date, 0, 10));
    }
}
