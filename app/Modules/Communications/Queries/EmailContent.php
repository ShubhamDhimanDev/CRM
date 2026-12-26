<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Models\Email;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Support\Facades\Storage;

/**
 * The formatted version of an email as a page of its own, and its files. The
 * html is not cleaned: the answer it goes out with takes every right from it
 * (`EmailContentController`).
 */
class EmailContent
{
    /**
     * Pictures inside an email that are shown, and the bytes of each.
     */
    private const int MAX_IMAGES = 10;

    private const int MAX_IMAGE_SIZE = 3_000_000;

    private const array IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public function __construct(private readonly MailboxProviders $providers) {}

    public function page(Email $email, bool $withImages): string
    {
        $html = (string) $email->html;

        if ($withImages) {
            $html = $this->withInlineImages($email, $html);
        }

        // The first <base> counts, so links open in a new tab.
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><base target="_blank">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<style>body{margin:12px;background:#fff;color:#111;font-family:system-ui,sans-serif;font-size:14px;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style>'
            .'</head><body>'.$html.'</body></html>';
    }

    /**
     * @param  array{id: string, path?: string, ...}  $file
     * @return string|null Null when the mailbox no longer has it
     *
     * @throws MailboxFailed
     */
    public function file(Email $email, array $file): ?string
    {
        if (isset($file['path'])) {
            return Storage::disk(StoreDocument::DISK)->get($file['path']);
        }

        $provider = $this->providers->working($email->mailbox) ?? throw new MailboxFailed(__('The mailbox this file is in is not connected.'));

        return $email->provider_message_id === null ? null : $provider->attachment($email->mailbox->user_id, $email->provider_message_id, $file['id']);
    }

    /**
     * Pictures the text names with `cid:`, put into the page itself.
     */
    private function withInlineImages(Email $email, string $html): string
    {
        $shown = 0;

        foreach ($email->attachments ?? [] as $file) {
            $contentId = $file['content_id'];

            if ($contentId === null || $shown >= self::MAX_IMAGES || $file['size'] > self::MAX_IMAGE_SIZE || ! in_array($file['type'], self::IMAGE_TYPES, true)) {
                continue;
            }

            $names = array_values(array_filter(
                ["cid:{$contentId}", 'cid:'.rawurlencode($contentId), 'cid:'.e($contentId)],
                fn (string $name): bool => str_contains($html, $name),
            ));

            if ($names === []) {
                continue;
            }

            $shown++;

            try {
                $contents = $this->file($email, $file);
            } catch (MailboxFailed) {
                break;
            }

            if ($contents !== null) {
                $html = str_replace($names, "data:{$file['type']};base64,".base64_encode($contents), $html);
            }
        }

        return $html;
    }
}
