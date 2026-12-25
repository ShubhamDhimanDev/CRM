<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\PublicLinkFactory;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use SensitiveParameter;

/**
 * A customer's link to one document (DES-0009 T8). Morph alias
 * `platform.public_link`.
 *
 * `token_hash` finds the link; `token` is encrypted and only read to send
 * the same link again. Neither leaves the server with the model.
 *
 * @property int $id
 * @property string $purpose
 * @property string $subject_type
 * @property int $subject_id
 * @property string $token_hash
 * @property string $token
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $first_viewed_at
 * @property CarbonImmutable|null $last_viewed_at
 * @property int $view_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Model|null $subject
 */
#[Fillable(['purpose', 'subject_type', 'subject_id', 'token_hash', 'token', 'expires_at', 'revoked_at', 'first_viewed_at', 'last_viewed_at', 'view_count'])]
#[Hidden(['token', 'token_hash'])]
#[UseFactory(PublicLinkFactory::class)]
class PublicLink extends Model
{
    /** @use HasFactory<PublicLinkFactory> */
    use HasFactory;

    public const string ALIAS = 'platform.public_link';

    public static function hashToken(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Whether the link still works. The document itself may refuse it too.
     */
    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at?->isPast() !== true;
    }

    /**
     * The address the customer opens. Whoever knows it can open the document.
     *
     * @throws DecryptException when the token was encrypted with a key that is gone
     */
    public function url(): string
    {
        return route('platform.public_links.show', ['token' => $this->token]);
    }

    /**
     * The links of a document.
     *
     * @param  Builder<$this>  $query
     * @param  string|null  $purpose  Null takes every purpose
     */
    #[Scope]
    protected function for(Builder $query, Model $subject, ?string $purpose = null): void
    {
        $query->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->when($purpose !== null, fn (Builder $query): Builder => $query->where('purpose', $purpose));
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('revoked_at')
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * The document the link opens.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'token' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'first_viewed_at' => 'immutable_datetime',
            'last_viewed_at' => 'immutable_datetime',
            'view_count' => 'integer',
        ];
    }
}
