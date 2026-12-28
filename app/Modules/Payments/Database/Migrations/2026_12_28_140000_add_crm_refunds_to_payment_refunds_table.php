<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds that people make in the CRM (DES-0023): by hand, with a `method`
 * and no gateway, or at the gateway, without `external_id` until the gateway
 * answered. Refunds count towards the balance of the invoice now, so those
 * that are here already are added up once.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->changeGatewayColumns(isNullable: true);

        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->string('method', 20)->nullable()->after('payment_id');
            $table->string('reference', 255)->nullable()->after('external_id');
            $table->uuid('idempotency_key')->nullable()->after('reference');
            $table->string('failure_reason', 255)->nullable()->after('failed_at');
            $table->foreignId('requested_by')->nullable()->after('failure_reason')->index()->constrained('users')->restrictOnDelete();
        });

        $this->addUpRefunds();
    }

    /**
     * Reverse the migrations. Refunds without a gateway do not fit the old
     * table and are lost.
     */
    public function down(): void
    {
        DB::table('payment_refunds')->whereNull('gateway')->orWhereNull('external_id')->delete();

        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropForeign(['requested_by']);
        });
        Schema::table('payment_refunds', function (Blueprint $table) {
            // SQLite does not drop a column that has an index.
            $table->dropIndex(['requested_by']);
        });
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropColumn(['requested_by', 'method', 'reference', 'idempotency_key', 'failure_reason']);
        });

        $this->changeGatewayColumns(isNullable: false);
    }

    private function changeGatewayColumns(bool $isNullable): void
    {
        $isMysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('payment_refunds', function (Blueprint $table) use ($isNullable, $isMysql) {
            $table->string('gateway', 50)->nullable($isNullable)->change();
            $externalId = $table->string('external_id', 191)->nullable($isNullable);

            if ($isMysql) {
                $externalId->collation('utf8mb4_bin');
            }

            $externalId->change();
        });
    }

    /**
     * In PHP, because a sum in SQL is not exact on every database. A refund
     * counts only as far as more was paid than is owed, as in
     * `UpdateInvoiceBalance`.
     */
    private function addUpRefunds(): void
    {
        $sums = [];
        $refunds = DB::table('payment_refunds')
            ->join('payments', 'payments.id', '=', 'payment_refunds.payment_id')
            ->whereNull('payment_refunds.failed_at')
            ->where('payments.status', 'succeeded')
            ->orderBy('payment_refunds.id')
            ->get(['payments.invoice_id', 'payment_refunds.amount']);

        foreach ($refunds as $refund) {
            $sums[$refund->invoice_id] = bcadd($sums[$refund->invoice_id] ?? '0', $this->decimal($refund->amount), 4);
        }

        foreach ($sums as $id => $refunded) {
            $invoice = DB::table('invoices')->where('id', $id)->first(['status', 'total', 'amount_paid']);
            $owed = $invoice->status === 'void' ? '0' : $this->decimal($invoice->total);
            $overpaid = bcsub($this->decimal($invoice->amount_paid), $owed, 4);
            $counted = match (true) {
                bccomp($overpaid, '0', 4) <= 0 => '0',
                bccomp($refunded, $overpaid, 4) > 0 => $overpaid,
                default => $refunded,
            };

            DB::table('invoices')->where('id', $id)->update([
                'refunded_total' => $refunded,
                'balance_due' => bcsub($counted, $overpaid, 4),
            ]);
        }
    }

    /**
     * @return numeric-string
     */
    private function decimal(mixed $stored): string
    {
        // SQLite gives numbers, the other databases text.
        return match (true) {
            is_int($stored) => (string) $stored,
            is_float($stored) => $this->decimal(number_format($stored, 4, '.', '')),
            is_string($stored) && is_numeric($stored) => $stored,
            default => throw new UnexpectedValueException('An amount is not a number.'),
        };
    }
};
