<?php

namespace App\Modules\Integrations\Adapters\Google;

use App\Modules\Communications\Data\EmailAttachment;
use App\Modules\Communications\Data\EmailEnvelope;
use App\Modules\Communications\Data\FetchedEmail;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;

/**
 * Reads a message of the Gmail API. Everything in it was written by
 * strangers, so nothing is assumed to be there or to be of the right kind.
 */
class GmailMessage
{
    /**
     * Parts inside parts that are followed.
     */
    private const int MAX_DEPTH = 20;

    private const int MAX_ATTACHMENTS = 100;

    private const int MAX_REPLY_TO = 5;

    private const int NAME_MAX = 200;

    public function __construct(private readonly AddressList $addresses) {}

    /**
     * @param  array<array-key, mixed>  $message
     * @param  list<string>  $ignoredLabels
     */
    public function envelope(array $message, array $ignoredLabels): EmailEnvelope
    {
        $headers = $this->headers($message['payload'] ?? null);
        $labels = is_array($message['labelIds'] ?? null) ? $message['labelIds'] : [];
        $subject = isset($headers['subject']) ? trim(AddressList::decode($headers['subject'])) : '';
        $milliseconds = $message['internalDate'] ?? null;

        return new EmailEnvelope(
            id: $this->text($message['id'] ?? null),
            threadId: $this->text($message['threadId'] ?? null),
            from: $this->addresses->parse($headers['from'] ?? null)[0] ?? null,
            to: $this->addresses->parse($headers['to'] ?? null),
            cc: $this->addresses->parse($headers['cc'] ?? null),
            bcc: $this->addresses->parse($headers['bcc'] ?? null),
            subject: $subject === '' ? null : $subject,
            occurredAt: is_numeric($milliseconds) ? CarbonImmutable::createFromTimestamp(intdiv((int) $milliseconds, 1000)) : CarbonImmutable::now()->startOfSecond(),
            isSent: in_array('SENT', $labels, true),
            isIgnored: array_intersect($ignoredLabels, $labels) !== [],
            isAutomatic: $this->isAutomatic($headers),
            messageId: $headers['message-id'] ?? null,
            references: $headers['references'] ?? null,
            reference: $headers[strtolower(GmailComposer::REFERENCE_HEADER)] ?? null,
            replyTo: array_slice($this->addresses->parse($headers['reply-to'] ?? null), 0, self::MAX_REPLY_TO),
        );
    }

    /**
     * @param  array<array-key, mixed>  $message
     * @param  list<string>  $ignoredLabels
     * @param  Closure(string): (string|null)  $download  Gets a long text by its attachment id
     */
    public function email(array $message, array $ignoredLabels, Closure $download): FetchedEmail
    {
        $texts = [];
        $htmls = [];
        $attachments = [];

        foreach ($this->parts($message['payload'] ?? null) as $part) {
            $type = strtolower($this->text($part['mimeType'] ?? null));
            $name = $this->text($part['filename'] ?? null);
            $headers = $this->headers($part);

            if ($name === '' && in_array($type, ['text/plain', 'text/html'], true) && ! str_starts_with(strtolower($headers['content-disposition'] ?? ''), 'attachment')) {
                $content = $this->utf8($this->content($part, $download), $headers['content-type'] ?? '');

                if ($type === 'text/html') {
                    $htmls[] = $content;
                } else {
                    $texts[] = $content;
                }

                continue;
            }

            if (count($attachments) < self::MAX_ATTACHMENTS && ! str_starts_with($type, 'multipart/')) {
                $attachments[] = $this->attachment($part, $type, $name, $headers);
            }
        }

        return new FetchedEmail(
            $this->envelope($message, $ignoredLabels),
            $texts === [] ? null : implode("\n", $texts),
            $htmls === [] ? null : implode("\n", $htmls),
            $attachments,
        );
    }

    /**
     * The contents of one part.
     *
     * @param  array<array-key, mixed>  $message
     * @param  Closure(string): (string|null)  $download
     */
    public function contentOf(array $message, string $partId, Closure $download): ?string
    {
        foreach ($this->parts($message['payload'] ?? null) as $part) {
            if ($this->partId($part) === $partId) {
                return $this->content($part, $download);
            }
        }

        return null;
    }

    /**
     * The API's form of base64.
     */
    public static function decode(mixed $data): ?string
    {
        $decoded = is_string($data) ? base64_decode(strtr($data, '-_', '+/'), strict: false) : false;

        return $decoded === false ? null : $decoded;
    }

    /**
     * Every part that holds something itself. An email attached to an email
     * is one attachment, not more text.
     *
     * @return list<array<array-key, mixed>>
     */
    private function parts(mixed $part, int $depth = 0): array
    {
        if (! is_array($part) || $depth > self::MAX_DEPTH) {
            return [];
        }

        $children = $part['parts'] ?? null;

        if (! is_array($children) || $children === [] || $this->text($part['filename'] ?? null) !== '' || strtolower($this->text($part['mimeType'] ?? null)) === 'message/rfc822') {
            return [$part];
        }

        $parts = [];

        foreach ($children as $child) {
            array_push($parts, ...$this->parts($child, $depth + 1));
        }

        return $parts;
    }

    /**
     * @param  array<array-key, mixed>  $part
     * @param  array<string, string>  $headers
     */
    private function attachment(array $part, string $type, string $name, array $headers): EmailAttachment
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', mb_scrub(AddressList::decode($name))));
        $contentId = trim($headers['content-id'] ?? '', " \t<>");
        $body = is_array($part['body'] ?? null) ? $part['body'] : [];

        return new EmailAttachment(
            id: $this->partId($part),
            name: $name === '' ? ($type === 'message/rfc822' ? __('Email').'.eml' : __('File')) : Str::limit($name, self::NAME_MAX, ''),
            type: Str::limit($type === '' ? 'application/octet-stream' : $type, 100, ''),
            size: is_int($body['size'] ?? null) ? $body['size'] : 0,
            contentId: $contentId === '' ? null : Str::limit(mb_scrub($contentId), self::NAME_MAX, ''),
        );
    }

    /**
     * The first part of an email without parts has the number "".
     *
     * @param  array<array-key, mixed>  $part
     */
    private function partId(array $part): string
    {
        $id = $this->text($part['partId'] ?? null);

        return $id === '' ? '0' : Str::limit($id, 50, '');
    }

    /**
     * @param  array<array-key, mixed>  $part
     * @param  Closure(string): (string|null)  $download
     */
    private function content(array $part, Closure $download): string
    {
        $body = is_array($part['body'] ?? null) ? $part['body'] : [];
        $attachmentId = $this->text($body['attachmentId'] ?? null);

        return ($attachmentId === '' ? self::decode($body['data'] ?? null) : $download($attachmentId)) ?? '';
    }

    /**
     * Google sends most texts as UTF-8 whatever their header says, so the
     * header counts only for a text that is not.
     */
    private function utf8(string $content, string $contentType): string
    {
        $charset = preg_match('/charset\s*=\s*"?([A-Za-z0-9._:-]+)/i', $contentType, $match) === 1 ? strtoupper($match[1]) : '';
        $isEscaped = str_starts_with($charset, 'ISO-2022') && str_contains($content, "\x1B");

        if (! mb_check_encoding($content, 'UTF-8') || $isEscaped) {
            $converted = in_array($charset, ['', 'UTF-8', 'US-ASCII'], true) ? false : @iconv($charset, 'UTF-8//IGNORE', $content);
            $content = $converted === false || $converted === '' ? mb_convert_encoding($content, 'UTF-8', 'Windows-1252') : $converted;
        }

        return str_replace("\0", '', mb_scrub((string) $content));
    }

    /**
     * Out-of-office answers, bounces, lists and mailings.
     *
     * @param  array<string, string>  $headers
     */
    private function isAutomatic(array $headers): bool
    {
        $submitted = strtolower(trim($headers['auto-submitted'] ?? 'no'));

        return ($submitted !== 'no' && $submitted !== '')
            || isset($headers['x-autoreply'])
            || isset($headers['x-autorespond'])
            || isset($headers['list-unsubscribe'])
            || in_array(strtolower(trim($headers['precedence'] ?? '')), ['bulk', 'junk', 'list', 'auto_reply'], true);
    }

    /**
     * By lower-case name; the first of several with one name counts.
     *
     * @return array<string, string>
     */
    private function headers(mixed $part): array
    {
        $headers = [];

        foreach (is_array($part) && is_array($part['headers'] ?? null) ? $part['headers'] : [] as $header) {
            if (is_array($header) && is_string($header['name'] ?? null) && is_string($header['value'] ?? null)) {
                $headers[strtolower($header['name'])] ??= mb_scrub(trim((string) preg_replace('/[\r\n\0]+\s*/', ' ', $header['value'])));
            }
        }

        return $headers;
    }

    private function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }
}
