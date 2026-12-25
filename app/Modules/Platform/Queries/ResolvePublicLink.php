<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PublicLinkRegistry;
use App\Modules\Platform\Data\OpenedPublicLink;
use App\Modules\Platform\Models\PublicLink;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Finds the document behind a token (DES-0009 "Public links").
 */
class ResolvePublicLink
{
    public function __construct(
        private readonly PublicLinkRegistry $purposes,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * Null for every reason a link does not work: unknown, expired, revoked,
     * its module switched off, its document gone or in a state that refuses it.
     *
     * @param  string|null  $purpose  Accept only links of this purpose
     */
    public function handle(#[SensitiveParameter] string $token, ?string $purpose = null): ?OpenedPublicLink
    {
        $found = $this->find($token, $purpose);

        return $found !== null && $found->link->isActive() && $found->handler->allows($found->link, $found->subject) ? $found : null;
    }

    /**
     * What the document's module tells a customer whose link worked once; null
     * for a token that never was one of ours, or when there is nothing to say.
     */
    public function closedReason(#[SensitiveParameter] string $token, ?string $purpose = null): ?string
    {
        $found = $this->find($token, $purpose);

        return $found?->handler->closedReason($found->link, $found->subject);
    }

    /**
     * The document of a token, whether or not the link still opens it.
     */
    private function find(#[SensitiveParameter] string $token, ?string $purpose): ?OpenedPublicLink
    {
        $link = PublicLink::query()->where('token_hash', PublicLink::hashToken($token))->first();

        if ($link === null || ($purpose !== null && $link->purpose !== $purpose)) {
            return null;
        }

        if (! $this->purposes->has($link->purpose) || ! $this->modules->isEnabled(Str::before($link->purpose, '.'))) {
            return null;
        }

        $subject = $link->subject;

        return $subject === null ? null : new OpenedPublicLink($link, $subject, $this->purposes->handler($link->purpose));
    }
}
