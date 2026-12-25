<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\PublicLinkRegistry;
use App\Modules\Platform\Models\PublicLink;
use DateTimeInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Gives the link a customer opens a document with (DES-0009 T8, "Public
 * links"): the active one, so that sending again sends the same address, or a
 * new one. `PublicLink::url()` is the address.
 *
 * The caller authorises sending the document.
 */
class IssuePublicLink
{
    public const int TOKEN_LENGTH = 40;

    public function __construct(private readonly PublicLinkRegistry $purposes) {}

    /**
     * @param  string  $purpose  A registered purpose, for example `billing.invoice_view`
     * @param  DateTimeInterface|null  $expiresAt  Also applies to a link that exists already; null never expires
     *
     * @throws InvalidArgumentException when no module registered the purpose
     */
    public function handle(Model $subject, string $purpose, ?DateTimeInterface $expiresAt = null): PublicLink
    {
        if (! $this->purposes->has($purpose)) {
            throw new InvalidArgumentException("Public link purpose [{$purpose}] is not registered.");
        }

        return DB::transaction(function () use ($subject, $purpose, $expiresAt): PublicLink {
            // Two sends at once wait here, so the second finds the link of the first.
            $subject->newQueryWithoutScopes()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();

            $link = PublicLink::query()->for($subject, $purpose)->active()->latest('id')->first();

            if ($link !== null && $this->canBeSentAgain($link)) {
                $link->update(['expires_at' => $expiresAt]);

                return $link;
            }

            $token = Str::random(self::TOKEN_LENGTH);

            return PublicLink::query()->create([
                'purpose' => $purpose,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'token_hash' => PublicLink::hashToken($token),
                'token' => $token,
                'expires_at' => $expiresAt,
            ]);
        });
    }

    /**
     * A token encrypted with a key that is gone still opens the document for
     * whoever has the link, but it cannot be read to send it again.
     */
    private function canBeSentAgain(PublicLink $link): bool
    {
        try {
            $link->url();

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
