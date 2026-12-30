<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Data\CallNotStarted;
use App\Modules\Activities\Data\OutgoingCall;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Activities\Queries\Telephony;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Calls the customer of a record (DES-0034, #12): the user's own phone rings
 * first, then the customer's. `EndPhoneCall` logs the call when it is over.
 * The caller authorises viewing the record.
 */
class StartPhoneCall
{
    public function __construct(private readonly Telephony $telephony) {}

    /**
     * @throws ValidationException keyed `call`
     */
    public function handle(User $user, TimelineTarget $target, Model $record): PhoneCall
    {
        $contact = Contact::query()->find($target->contactIdOf($record));
        $provider = $this->telephony->find();

        if ($provider === null) {
            throw $this->refused(__('No phone service is connected.'));
        }

        if ($user->phone === null) {
            throw $this->refused(__('Add your own phone number to your profile first. It rings before the customer is called.'));
        }

        if ($contact?->phone_e164 === null) {
            throw $this->refused(__('The customer has no phone number that can be called.'));
        }

        $call = PhoneCall::query()->create([
            'provider' => $provider->key(),
            'direction' => CallDirection::Outbound,
            'phone' => $contact->phone_e164,
            'contact_id' => $contact->id,
            'context_type' => $record->getMorphClass(),
            'context_id' => $record->getKey(),
            'user_id' => $user->id,
            'started_at' => CarbonImmutable::now(),
        ]);

        try {
            $call->update(['external_id' => $provider->call(new OutgoingCall($call->id, $user->phone, $contact->phone_e164))]);
        } catch (CallNotStarted $exception) {
            $call->update(['ended_at' => CarbonImmutable::now()]);

            throw $this->refused($exception->getMessage());
        }

        return $call;
    }

    private function refused(string $reason): ValidationException
    {
        return ValidationException::withMessages(['call' => $reason]);
    }
}
