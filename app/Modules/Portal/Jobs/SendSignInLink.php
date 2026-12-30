<?php

namespace App\Modules\Portal\Jobs;

use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Portal\Models\PortalSignIn;
use App\Modules\Portal\Notifications\SignInLink;
use App\Modules\Portal\PortalModule;
use App\Modules\Portal\Queries\FindPortalCustomer;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails a sign-in link, if a contact has the address (DES-0031). The page
 * that asks for it queues this for every address and answers the same, so
 * neither its words nor its speed tell who is a customer.
 */
class SendSignInLink implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const int TOKEN_LENGTH = 40;

    /**
     * How long a link works.
     */
    public const int MINUTES = 30;

    /**
     * One address gets this many links in the time a link works, so that
     * nobody can fill a customer's mailbox.
     */
    public const int LINKS_MAX = 3;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * @param  string  $email  As typed
     */
    public function __construct(public string $email)
    {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(FindPortalCustomer $findCustomer, ModuleRegistry $modules): void
    {
        $email = $modules->isEnabled(PortalModule::key()) ? $findCustomer->handle($this->email)?->email : null;

        if ($email === null || $this->hasEnoughLinks($email)) {
            return;
        }

        $token = Str::random(self::TOKEN_LENGTH);
        $signIn = PortalSignIn::query()->create([
            'email' => $email,
            'token_hash' => PortalSignIn::hashToken($token),
            'expires_at' => now()->addMinutes(self::MINUTES),
        ]);

        try {
            Notification::route('mail', $email)->notifyNow(new SignInLink($token));
        } catch (Throwable $exception) {
            // It never arrived, so it does not count.
            $signIn->delete();

            throw $exception;
        }
    }

    private function hasEnoughLinks(string $email): bool
    {
        return PortalSignIn::query()->where('email', $email)->where('created_at', '>', now()->subMinutes(self::MINUTES))->count() >= self::LINKS_MAX;
    }
}
