<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Database\Factories\TagFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A tag of the install's one shared vocabulary (DES-0005 C7), attached to
 * records of any record type that takes tags through the `taggables` pivot
 * (`Contracts\Concerns\HasTags`).
 *
 * Unique by `normalized_name` (trimmed, single spaces, lower-cased, ADR-0007
 * case rule); `name` keeps the spelling first entered. Tags are written
 * only by the Platform tag Actions (`SyncRecordTags`, `RenameTag`,
 * `SetTagColour`, `MergeTags`, `DeleteTag`), which validate and audit every
 * change. Morph alias `platform.tag` (DES-0003 A9).
 *
 * @property int $id
 * @property string $name
 * @property string $normalized_name
 * @property string|null $colour
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable(['name', 'normalized_name', 'colour', 'created_by'])]
#[UseFactory(TagFactory::class)]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    /**
     * The most characters a tag name has (`tags.name`, `tags.normalized_name`).
     */
    public const int MAX_LENGTH = 50;

    /**
     * The pivot table between tags and records.
     */
    public const string PIVOT_TABLE = 'taggables';

    /**
     * A name as entered, tidied: trimmed with single spaces.
     */
    public static function tidy(string $name): string
    {
        return Str::squish($name);
    }

    /**
     * The unique form of a name: tidied and lower-cased.
     */
    public static function normalize(string $name): string
    {
        return mb_strtolower(self::tidy($name));
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Tags whose normalised name starts with the given text.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function named(Builder $query, string $prefix): void
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], self::normalize($prefix));

        $query->whereRaw("normalized_name like ? escape '!'", [$escaped.'%']);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
        ];
    }
}
