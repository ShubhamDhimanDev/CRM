<?php

namespace App\Modules\Portal\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/**
 * A sign-in link sent to a customer (DES-0031). It works once, for a short
 * time. Pruned daily by `model:prune`.
 *
 * @property int $id
 * @property string $email Lowercase
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['email', 'token_hash', 'expires_at', 'used_at'])]
#[Hidden(['token_hash'])]
class PortalSignIn extends Model
{
    use MassPrunable;

    public const string ALIAS = 'portal.sign_in';

    public static function hashToken(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The link with this token, while it can still be used.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function usable(Builder $query, #[SensitiveParameter] string $token): void
    {
        $query->where('token_hash', self::hashToken($token))->whereNull('used_at')->where('expires_at', '>', now());
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now()->subDay());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
        ];
    }
}
