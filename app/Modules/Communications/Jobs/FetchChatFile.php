<?php

namespace App\Modules\Communications\Jobs;

use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Keeps the CRM's own copy of a file a customer sent (DES-0036): the messaging
 * app deletes it after a few days. It gets a name of the CRM's own on the
 * private disk. After the last try the chat says that the file is missing.
 */
class FetchChatFile implements ShouldQueue
{
    use Queueable;

    /**
     * The largest file that is kept; a worker holds it in memory.
     */
    public const int MAX_BYTES = 25 * 1024 * 1024;

    private const string FOLDER = 'chats';

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300, 1800, 7200];

    /**
     * Below `retry_after` of the queue connection.
     */
    public int $timeout = 85;

    public function __construct(public int $messageId)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    public function handle(ChatProviders $providers): void
    {
        $message = ChatMessage::query()->with('chat')->find($this->messageId);
        $file = $message?->file;

        if ($message === null || $file === null || isset($file['path'])) {
            return;
        }

        $provider = $providers->working($message->chat);

        if ($provider === null) {
            throw new ChatFailed(__('The account this chat was written to is not connected any more.'), canRetry: true);
        }

        try {
            $fetched = $provider->file($file['id'], self::MAX_BYTES);
            $contents = $fetched->contents;
        } catch (ChatFailed $exception) {
            if (! $exception->canRetry) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }

        $path = self::FOLDER."/{$message->chat_id}/".Str::uuid()->toString();
        $disk = Storage::disk(StoreDocument::DISK);

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('A file of a chat could not be stored.');
        }

        // The contact may have been erased in the meantime.
        $isKept = DB::transaction(function () use ($file, $path, $contents, $fetched): bool {
            $message = ChatMessage::query()->lockForUpdate()->find($this->messageId);

            return $message !== null && ! isset($message->file['path'])
                && $message->update(['file' => [...array_diff_key($file, ['problem' => true]), 'path' => $path, 'size' => strlen($contents), 'type' => $fetched->type ?? $file['type']]]);
        });

        if (! $isKept) {
            $disk->delete($path);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $message = ChatMessage::query()->find($this->messageId);

        if ($message?->file !== null && ! isset($message->file['path'])) {
            $reason = $exception instanceof ChatFailed ? $exception->getMessage() : __('The file could not be stored.');
            $message->update(['file' => [...$message->file, 'problem' => $reason]]);
        }
    }
}
