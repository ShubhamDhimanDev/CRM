<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\LinkType;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A record of the CRM and its counterpart in the accounting system
 * (DES-0035). Morph alias `accounting.link`. Written before the counterpart
 * is created, so without an `external_id` a try was made whose end is not
 * known.
 *
 * @property int $id
 * @property string $system
 * @property string $organisation_id
 * @property LinkType $type
 * @property int $record_id
 * @property int $credit_note_id 0 when the type has none
 * @property int|null $invoice_id Null for a customer
 * @property string|null $external_id
 * @property Money|null $amount What it adds up to there
 * @property bool $is_own False for a customer somebody else made there
 * @property string|null $fingerprint Of the customer as it was sent last
 * @property int $refusals How often creating it was refused
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['system', 'organisation_id', 'type', 'record_id', 'credit_note_id', 'invoice_id', 'external_id', 'amount', 'is_own', 'fingerprint', 'refusals'])]
class AccountingLink extends Model
{
    public const string ALIAS = 'accounting.link';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['credit_note_id' => 0, 'is_own' => true, 'refusals' => 0];

    /**
     * Stays the same until the system refuses, so that a repeated call
     * creates nothing twice and a corrected one is not taken for the old.
     */
    public function idempotencyKey(): string
    {
        return "crm-{$this->type->value}-{$this->record_id}-{$this->id}-{$this->refusals}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LinkType::class,
            'record_id' => 'integer',
            'credit_note_id' => 'integer',
            'invoice_id' => 'integer',
            'amount' => AsMoney::class,
            'is_own' => 'boolean',
            'refusals' => 'integer',
        ];
    }
}
