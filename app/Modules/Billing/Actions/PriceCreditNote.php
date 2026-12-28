<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Data\PricedCreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Queries\CreditedLines;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Checks what is credited per line of an invoice and works out the tax in it
 * (DES-0023 "GST"). `IssueCreditNote` stores the result, the preview only
 * shows it. It writes nothing.
 *
 * The tax is the share the line itself was charged, not a new calculation
 * from the rate, because the invoice can round per document. It is worked out
 * from everything credited on the line so far, so several credit notes
 * together never take back more or less tax than the invoice charged.
 */
class PriceCreditNote
{
    use MoneyRules;

    public function __construct(
        private readonly CreditedLines $creditedLines,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @param  array<int, string>  $amounts  With tax, by the id of the invoice line
     *
     * @throws ValidationException keyed `amounts.<line id>` or `amounts`
     */
    public function handle(Invoice $invoice, array $amounts): PricedCreditNote
    {
        $currency = Currency::of($invoice->currency);
        $amounts = array_filter(array_map(trim(...), $amounts), fn (string $amount): bool => $amount !== '');
        Validator::make(
            ['amounts' => $amounts],
            ['amounts.*' => $this->amountRules($currency)],
            attributes: ['amounts.*' => __('amount')],
        )->validate();

        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('position')->orderBy('id')->get();

        if (array_diff(array_keys($amounts), $lines->modelKeys()) !== []) {
            throw ValidationException::withMessages(['amounts' => __('These lines are not on the invoice. Open it again.')]);
        }

        $credited = $this->creditedLines->of($invoice);
        $priced = [];
        $errors = [];
        [$net, $tax, $total] = [Money::zero(), Money::zero(), Money::zero()];

        foreach ($lines as $line) {
            $amount = $amounts[$line->id] ?? '0';
            $lineTotal = is_numeric($amount) ? Money::of($amount) : Money::zero();

            if ($lineTotal->isZero()) {
                continue;
            }

            $before = $credited[$line->id] ?? ['tax' => Money::zero(), 'total' => Money::zero()];
            $left = $line->total->minus($before['total']);

            if ($lineTotal->compare($left) > 0) {
                $errors["amounts.{$line->id}"] = __('Only :amount is left to credit on this line.', ['amount' => $this->moneyFormatter->format($left)]);

                continue;
            }

            $lineTax = $this->tax($line, $before, $lineTotal, $currency);
            $priced[] = ['line' => $line, 'net' => $lineTotal->minus($lineTax), 'tax' => $lineTax, 'total' => $lineTotal];
            $net = $net->plus($lineTotal)->minus($lineTax);
            $tax = $tax->plus($lineTax);
            $total = $total->plus($lineTotal);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new PricedCreditNote($priced, $net, $tax, $total);
    }

    /**
     * The tax up to and with this amount, less the tax credited before.
     *
     * @param  array{tax: Money, total: Money}  $before
     */
    private function tax(InvoiceLine $line, array $before, Money $amount, Currency $currency): Money
    {
        $upToNow = $line->tax->portion($before['total']->plus($amount)->amount, $line->total->amount, $currency);
        $tax = $upToNow->minus($before['tax']);

        // Only a voided credit note in between can leave a cent the wrong way round.
        return match (true) {
            $tax->isNegative() => Money::zero(),
            $tax->compare($amount) > 0 => $amount,
            default => $tax,
        };
    }
}
