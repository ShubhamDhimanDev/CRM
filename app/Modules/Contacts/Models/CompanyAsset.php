<?php

namespace App\Modules\Contacts\Models;

use App\Modules\Contacts\Database\Factories\CompanyAssetFactory;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a company owns that work is done on, such as a vehicle or a
 * machine (DES-0026). Morph alias `contacts.company_asset`; custom fields.
 *
 * What it is called and what `identifier` is called, such as "Registration",
 * are settings (`CompanyAssetSettings`). It has no access of its own: who sees
 * the company sees it. It is archived, never deleted, as deals refer to it.
 *
 * @property int $id
 * @property int $company_id
 * @property string $identifier
 * @property string|null $name
 * @property string|null $notes
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company $company
 */
#[Fillable(['company_id', 'identifier', 'name', 'notes', 'archived_at', 'created_by'])]
#[UseFactory(CompanyAssetFactory::class)]
class CompanyAsset extends Model
{
    /** @use HasFactory<CompanyAssetFactory> */
    use HasCustomFields, HasFactory, RecordsAudit;

    public const string ALIAS = 'contacts.company_asset';

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function auditLabel(): ?string
    {
        return $this->identifier;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'created_by' => 'integer',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
