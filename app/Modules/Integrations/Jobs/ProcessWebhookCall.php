<?php

namespace App\Modules\Integrations\Jobs;

use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Events\WebhookCallFailed;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\ContextKey;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Handles one stored webhook on the `webhooks` queue (DES-0004 "Inbound
 * webhook pipeline", steps 7 to 10). Unique per call, so it never runs twice
 * at the same time. Carries the id only, never the payload.
 *
 * Five tries with growing waits; when the provider names a wait, that one is
 * used. After the last try the call is `failed` and `WebhookCallFailed`
 * alerts the connection managers. A call whose module was switched off, or
 * whose provider was removed, meanwhile becomes `ignored`; so does one the
 * handler has no use for now.
 *
 * What a handler throws may hold parts of the payload, so only the class and
 * place of an unknown exception are kept, in the log, in `last_error` and in
 * `failed_jobs`. What it writes to the audit log is marked as done by the
 * provider, not by a person.
 */
class ProcessWebhookCall implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * Seconds the uniqueness lock lasts if the job is lost: longer than all
     * tries with the longest waits.
     */
    public int $uniqueFor = 21600;

    public function __construct(public int $callId)
    {
        $this->onQueue(QueueName::Webhooks->value);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->callId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(ProviderRegistry $providers, ActiveConnection $connections): void
    {
        $call = WebhookCall::query()->find($this->callId);

        if ($call === null || ! $call->status->isOpen()) {
            return;
        }

        $handler = $providers->webhookHandlerFor($call->provider);

        if ($handler === null || ! $connections->isSwitchedOn($call->provider)) {
            $call->update(['status' => WebhookStatus::Ignored]);

            return;
        }

        $call->update(['status' => WebhookStatus::Processing, 'attempts' => $call->attempts + 1]);

        try {
            Context::scope(fn () => $handler->process($call), hidden: [
                ContextKey::AuditSource->value => AuditSource::Webhook->value,
                ContextKey::Origin->value => "{$call->provider} webhook",
            ]);
        } catch (WebhookIgnored $exception) {
            $call->update([
                'status' => WebhookStatus::Ignored,
                'last_error' => mb_substr($exception->getMessage(), 0, WebhookCall::MAX_ERROR_LENGTH),
            ]);

            return;
        } catch (IntegrationRequestFailed $exception) {
            $this->storeError($call, $exception->getMessage());

            if ($exception->retryAfter === null) {
                throw $exception;
            }

            $this->release($exception->retryAfter);

            return;
        } catch (Throwable $exception) {
            $message = 'Handling the webhook failed ('.class_basename($exception).').';

            Log::channel('integrations')->error('Webhook handling threw an exception.', [
                'provider' => $call->provider,
                'webhook_call_id' => $call->id,
                'exception' => $exception::class,
                'at' => Str::after($exception->getFile(), base_path()).':'.$exception->getLine(),
            ]);
            $this->storeError($call, $message);

            throw new RuntimeException($message);
        }

        $call->update([
            'status' => WebhookStatus::Processed,
            'processed_at' => now(),
            'last_error' => null,
        ]);
    }

    /**
     * The last try failed, or the worker gave up on the job.
     */
    public function failed(?Throwable $exception): void
    {
        $call = WebhookCall::query()->find($this->callId);

        if ($call === null || ! $call->status->isOpen()) {
            return;
        }

        $call->update([
            'status' => WebhookStatus::Failed,
            'last_error' => $call->last_error ?? 'The worker stopped before it was handled.',
        ]);

        WebhookCallFailed::dispatch($call->id, $call->provider);
    }

    private function storeError(WebhookCall $call, string $message): void
    {
        $call->update(['last_error' => mb_substr($message, 0, WebhookCall::MAX_ERROR_LENGTH)]);
    }
}
