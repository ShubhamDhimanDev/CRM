<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Database\Factories\CreditNoteFactory;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A credit note on an issued invoice (DES-0023, #50). Morph alias
 * `billing.credit_note`.
 *
 * Contact, owner and team are those of the invoice, so whoever sees the
 * invoice sees it. The amounts are positive; they lower what the customer
 * owes. After issuing, only its email, PDF and voiding change it.
 *
 * @property int $id
 * @property string $number
 * @property int $invoice_id
 * @property int $contact_id
 * @property int|null $owner_id
 * @property int|null $team_id
 * @property CreditNoteStatus $status
 * @property string $currency
 * @property string $reason
 * @property Money $net_total
 * @property Money $tax_total
 * @property Money $total
 * @property string $issue_date
 * @property string $title
 * @property array<string, mixed> $seller
 * @property array<string, mixed> $customer
 * @property string|null $pdf_path
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property int|null $issued_by
 * @property int|null $voided_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Invoice $invoice
 * @property-read Contact $contact
 * @property-read User|null $owner
 * @property-read Team|null $team
 * @property-read User|null $issuer
 * @property-read User|null $voider
 * @property-read Collection<int, CreditNoteLine> $lines
 */
#[Fillable(['number', 'invoice_id', 'contact_id', 'owner_id', 'team_id', 'status', 'currency', 'reason', 'net_total', 'tax_total', 'total', 'issue_date', 'title', 'seller', 'customer', 'pdf_path', 'sent_at', 'voided_at', 'void_reason', 'issued_by', 'voided_by'])]
#[UseFactory(CreditNoteFactory::class)]
class CreditNote extends Model implements HasVisibility
{
    /** @use HasFactory<CreditNoteFactory> */
    use AppliesVisibility, HasFactory, RecordsAudit;

    public const string ALIAS = 'billing.credit_note';

    /**
     * The number sequence of its numbers.
     */
    public const string NUMBER_SEQUENCE = 'billing.credit_note';

    /**
     * The scoped ability to credit an invoice.
     */
    public const string ISSUE_PERMISSION = 'billing.credit_note.issue';

    public const string VOID_PERMISSION = 'billing.credit_note.void';

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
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
     * @return HasMany<CreditNoteLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CreditNoteLine::class)->orderBy('position')->orderBy('id');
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
            'invoice_id' => 'integer',
            'contact_id' => 'integer',
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'status' => CreditNoteStatus::class,
            'net_total' => AsMoney::rounded(),
            'tax_total' => AsMoney::rounded(),
            'total' => AsMoney::rounded(),
            'seller' => 'array',
            'customer' => 'array',
            'sent_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'issued_by' => 'integer',
            'voided_by' => 'integer',
        ];
    }
}
