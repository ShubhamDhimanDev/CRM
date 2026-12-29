<?php

namespace App\Modules\Contacts\Actions;

use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Sets when a company pays, how much it may owe and whether it is on hold
 * (DES-0026). Invoices issued before keep their due date. The caller
 * authorises `setTerms` on the company; `RecordsAudit` records the change.
 */
class SetCompanyTerms
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  int|null  $dueDays  Null for the payment terms of the settings
     * @param  string|null  $creditLimit  A plain decimal; null for no limit
     *
     * @throws ValidationException keyed `payment_due_days`, `credit_limit` or `hold_reason`
     */
    public function handle(Company $company, ?int $dueDays, ?string $creditLimit, bool $isOnHold, ?string $holdReason): Company
    {
        $holdReason = $isOnHold && trim((string) $holdReason) !== '' ? trim((string) $holdReason) : null;

        Validator::make(['payment_due_days' => $dueDays, 'hold_reason' => $holdReason], [
            'payment_due_days' => ['nullable', 'integer', 'between:0,'.PaymentTermsSettings::DUE_DAYS_MAX],
            'hold_reason' => ['nullable', 'string', 'max:255'],
        ])->validate();
        $limit = $this->limit($creditLimit);

        return DB::transaction(function () use ($company, $dueDays, $limit, $isOnHold, $holdReason): Company {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $company->fill([
                'payment_due_days' => $dueDays,
                'credit_limit' => $limit,
                'is_on_hold' => $isOnHold,
                'hold_reason' => $holdReason,
            ])->save();

            return $company;
        });
    }

    /**
     * @throws ValidationException keyed `credit_limit`
     */
    private function limit(?string $value): ?Money
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $refuse = fn (string $message): ValidationException => ValidationException::withMessages(['credit_limit' => $message]);

        try {
            $limit = is_numeric($value) ? Money::of($value) : throw new InvalidArgumentException('Not a number.');
        } catch (InvalidArgumentException) {
            throw $refuse(__('Enter the limit as a number such as 5000.00.'));
        }

        $currency = $this->settings->get(RegionalSettings::class)->currency;

        return match (true) {
            $limit->isNegative() => throw $refuse(__('The limit cannot be negative.')),
            $currency === null => throw $refuse(__('Set the currency in the regional settings before entering amounts.')),
            ! $limit->rounded(Currency::of($currency))->isStorable() => throw $refuse(__('The limit is too large.')),
            default => $limit,
        };
    }
}
