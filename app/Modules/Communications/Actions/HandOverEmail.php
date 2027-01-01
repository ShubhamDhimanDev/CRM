<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Mail\EmailServiceTransport;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\EmailServices;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * Gives an email for a customer to the connected email service, else to the
 * mail server of `.env` (DES-0039). It writes nothing down.
 */
class HandOverEmail
{
    public function __construct(private readonly EmailServices $services) {}

    /**
     * @param  CustomerMessage  $message  Not stored for a test
     * @return string|null The id of the email
     *
     * @throws MessageNotDelivered
     */
    public function handle(string $address, CustomerMessage $message): ?string
    {
        $usesService = $this->services->active() !== null;

        try {
            return Mail::mailer($usesService ? EmailServiceTransport::MAILER : null)
                ->to($address)
                ->send(new CustomerEmail($message, isForService: $usesService))
                ?->getMessageId();
        } catch (RfcComplianceException) {
            throw new MessageNotDelivered(__('The email address is not valid.'), isFinal: true);
        } catch (TransportExceptionInterface $exception) {
            // Without the original, whose text can name the mail account.
            throw new MessageNotDelivered($exception->getCode() === 0
                ? __('The mail server could not be reached.')
                : __('The mail server refused the email (code :code).', ['code' => $exception->getCode()]));
        }
    }
}
