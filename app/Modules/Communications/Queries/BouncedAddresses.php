<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Models\BouncedAddress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The addresses emails came back from (DES-0039).
 */
class BouncedAddresses
{
    public function find(?string $email): ?BouncedAddress
    {
        $email = BouncedAddress::normalize($email);

        return $email === '' ? null : BouncedAddress::query()->where('email', $email)->first();
    }

    /**
     * Limits a query of contacts to those whose address bounced, or to the
     * others.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $contacts
     * @return Builder<TModel>
     */
    public function constrain(Builder $contacts, bool $hasBounced): Builder
    {
        return $contacts->whereExists(BouncedAddress::query()->whereColumn('bounced_addresses.email', 'contacts.email_normalized'), not: ! $hasBounced);
    }
}
