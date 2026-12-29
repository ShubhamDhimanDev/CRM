<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Database\Factories\InvoiceFactory;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Models\Team;
use App\Modules\Quotes\Models\Quote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An invoice of a deal (DES-0011 "Billing", #43-#45, #48). Morph alias
 * `billing.invoice`.
 *
 * A scoped record; owner and team come from the deal. A draft has no number.
 * Issuing sets the number, the days (`Y-m-d`, of the business) and the copies
 * of seller and customer; after that only its status, times and balance
 * change (V6). `origin` and `origin_ref` mark an automatic invoice (V3).
 * `needs_review` is a draft whose amount nobody has confirmed (V4).
 * `credited_total` and `refunded_total` add up its credit notes and refunds
 * (DES-0023).
 *
 * @property int $id
 * @property string|null $number
 * @property int $deal_id
 * @property int|null $quote_id
 * @property int $contact_id
 * @property int|null $company_id
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property InvoiceStatus $status
 * @property string|null $origin
 * @property string|null $origin_ref
 * @property bool $needs_review
 * @property string $currency
 * @property bool $prices_include_tax
 * @property TaxRounding $tax_rounding
 * @property DiscountType|null $discount_type
 * @property numeric-string|null $discount_value
 * @property Money $subtotal
 * @property Money $discount_total
 * @property Money $net_total
 * @property Money $tax_total
 * @property Money $total
 * @property Money $amount_paid
 * @property Money $credited_total
 * @property Money $refunded_total
 * @property Money $balance_due
 * @property string|null $issue_date
 * @property string|null $due_date
 * @property string|null $title
 * @property array<string, mixed>|null $seller
 * @property array<string, mixed>|null $customer
 * @property string|null $notes
 * @property string|null $pdf_path
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $viewed_at
 * @property CarbonImmutable|null $overdue_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property int|null $issued_by
 * @property int|null $voided_by
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Deal $deal
 * @property-read Quote|null $quote
 * @property-read Contact $contact
 * @property-read Company|null $company
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read User|null $issuer
 * @property-read User|null $voider
 * @property-read User|null $creator
 * @property-read Collection<int, InvoiceLine> $lines
 * @property-read Collection<int, CreditNote> $creditNotes
 */
#[Fillable(['number', 'deal_id', 'quote_id', 'contact_id', 'company_id', 'owner_id', 'team_id', 'status', 'origin', 'origin_ref', 'needs_review', 'currency', 'prices_include_tax', 'tax_rounding', 'discount_type', 'discount_value', 'subtotal', 'discount_total', 'net_total', 'tax_total', 'total', 'amount_paid', 'credited_total', 'refunded_total', 'balance_due', 'issue_date', 'due_date', 'title', 'seller', 'customer', 'notes', 'pdf_path', 'issued_at', 'sent_at', 'viewed_at', 'overdue_at', 'paid_at', 'voided_at', 'void_reason', 'issued_by', 'voided_by', 'created_by'])]
#[UseFactory(InvoiceFactory::class)]
class Invoice extends Model implements HasVisibility
{
    /** @use HasFactory<InvoiceFactory> */
    use AppliesVisibility, HasFactory, RecordsAudit;

    public const string ALIAS = 'billing.invoice';

    /**
     * The number sequence of its numbers.
     */
    public const string NUMBER_SEQUENCE = 'billing.invoice';

    /**
     * The purpose of the public link the customer opens it with.
     */
    public const string LINK_PURPOSE = 'billing.invoice_view';

    /**
     * The scoped view ability.
     */
    public const string VIEW_PERMISSION = 'billing.invoice.view';

    public const string CREATE_PERMISSION = 'billing.invoice.create';

    /**
     * The scoped ability to change and discard drafts.
     */
    public const string UPDATE_PERMISSION = 'billing.invoice.update';

    /**
     * The scoped ability to turn a draft into a numbered invoice.
     */
    public const string ISSUE_PERMISSION = 'billing.invoice.issue';

    public const string SEND_PERMISSION = 'billing.invoice.send';

    public const string VOID_PERMISSION = 'billing.invoice.void';

    public const string EXPORT_PERMISSION = 'billing.invoice.export';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'needs_review' => false,
        'subtotal' => '0.0000',
        'discount_total' => '0.0000',
        'net_total' => '0.0000',
        'tax_total' => '0.0000',
        'total' => '0.0000',
        'amount_paid' => '0.0000',
        'credited_total' => '0.0000',
        'refunded_total' => '0.0000',
        'balance_due' => '0.0000',
    ];

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /**
     * The accepted quote it was made from.
     *
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * The company it was issued to; null for a draft and for a private
     * customer (DES-0026).
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * With the void ones, in the order they were issued.
     *
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('id');
    }

    /**
     * What is owed after credit notes, before any payment. Nothing is owed on
     * a void invoice (V13).
     */
    public function amountOwed(): Money
    {
        return $this->status === InvoiceStatus::Void ? Money::zero() : $this->total->minus($this->credited_total);
    }

    /**
     * How much more was received than is owed, whether or not it was given
     * back since.
     */
    public function overpaid(): Money
    {
        return $this->atLeastZero($this->amount_paid->minus($this->amountOwed()));
    }

    /**
     * Money given back that the customer still owes, because no credit note
     * says otherwise (V7). It does not change the balance (DES-0023).
     */
    public function uncreditedRefunds(): Money
    {
        return $this->atLeastZero($this->refunded_total->minus($this->overpaid()));
    }

    /**
     * What payments, credit notes and refunds leave to pay; below zero what
     * the customer has to get back. `balance_due` holds it.
     */
    public function balance(): Money
    {
        return $this->amountOwed()->minus($this->amount_paid)->plus($this->refunded_total)->minus($this->uncreditedRefunds());
    }

    /**
     * What the customer still has to get back.
     */
    public function refundDue(): Money
    {
        return $this->atLeastZero(Money::zero()->minus($this->balance_due));
    }

    private function atLeastZero(Money $amount): Money
    {
        return $amount->isNegative() ? Money::zero() : $amount;
    }

    public function auditLabel(): ?string
    {
        return $this->number;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'quote_id' => 'integer',
            'contact_id' => 'integer',
            'company_id' => 'integer',
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'status' => InvoiceStatus::class,
            'needs_review' => 'boolean',
            'prices_include_tax' => 'boolean',
            'tax_rounding' => TaxRounding::class,
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:4',
            'subtotal' => AsMoney::rounded(),
            'discount_total' => AsMoney::rounded(),
            'net_total' => AsMoney::rounded(),
            'tax_total' => AsMoney::rounded(),
            'total' => AsMoney::rounded(),
            'amount_paid' => AsMoney::rounded(),
            'credited_total' => AsMoney::rounded(),
            'refunded_total' => AsMoney::rounded(),
            'balance_due' => AsMoney::rounded(),
            'seller' => 'array',
            'customer' => 'array',
            'issued_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'viewed_at' => 'immutable_datetime',
            'overdue_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'issued_by' => 'integer',
            'voided_by' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
