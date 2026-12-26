<?php

namespace App\Modules\Integrations\Adapters\Google;

use App\Modules\Communications\Data\EmailAddress;
use Illuminate\Support\Str;

/**
 * Reads the addresses of a `From`, `To` or `Cc` header (RFC 5322): names in
 * quotes with commas, comments, groups and encoded words. What is no address
 * is left out.
 */
class AddressList
{
    /**
     * A longer list belongs to a mailing.
     */
    private const int MAX_ADDRESSES = 500;

    private const int NAME_MAX = 150;

    /**
     * @return list<EmailAddress>
     */
    public function parse(?string $header): array
    {
        $addresses = [];

        foreach ($this->split((string) $header) as $entry) {
            $address = $this->address($entry);

            if ($address !== null) {
                $addresses[] = $address;
            }

            if (count($addresses) >= self::MAX_ADDRESSES) {
                break;
            }
        }

        return $addresses;
    }

    /**
     * Encoded words such as `=?UTF-8?Q?J=C3=BCrgen?=` as text.
     */
    public static function decode(string $text): string
    {
        if (! str_contains($text, '=?')) {
            return $text;
        }

        $decoded = @iconv_mime_decode($text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded === false ? $text : mb_scrub($decoded);
    }

    /**
     * At the commas and semicolons outside quotes, angle brackets and
     * comments. Comments are dropped, and so is the name of a group.
     *
     * @return list<string>
     */
    private function split(string $header): array
    {
        $entries = [];
        $entry = '';
        $isQuoted = false;
        $isAngled = false;
        $comments = 0;

        for ($index = 0, $length = strlen($header); $index < $length; $index++) {
            $character = $header[$index];

            if ($character === '\\' && ($isQuoted || $comments > 0)) {
                $entry .= $comments > 0 ? '' : $character.($header[$index + 1] ?? '');
                $index++;

                continue;
            }

            if ($comments > 0) {
                $comments += match ($character) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };

                continue;
            }

            if ($character === '"') {
                $isQuoted = ! $isQuoted;
            } elseif (! $isQuoted) {
                if ($character === '(') {
                    $comments = 1;

                    continue;
                }

                if (($character === ',' && ! $isAngled) || $character === ';') {
                    $entries[] = $entry;
                    $entry = '';
                    $isAngled = false;

                    continue;
                }

                if ($character === ':' && ! $isAngled) {
                    $entry = '';

                    continue;
                }

                $isAngled = match ($character) {
                    '<' => true,
                    '>' => false,
                    default => $isAngled,
                };
            }

            $entry .= $character;
        }

        return [...$entries, $entry];
    }

    private function address(string $entry): ?EmailAddress
    {
        $entry = trim($entry);
        $name = null;

        if (preg_match('/^(.*)<([^<>]*)>[^<>]*$/s', $entry, $match) === 1) {
            $name = trim($match[1]);
            $entry = trim($match[2]);
        }

        if (strlen($entry) > 255 || filter_var($entry, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false) {
            return null;
        }

        if ($name !== null && str_starts_with($name, '"')) {
            $name = (string) preg_replace('/\\\\(.)/s', '$1', trim($name, '"'));
        }

        $name = $name === null ? '' : trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', mb_scrub(self::decode($name))));

        return new EmailAddress($entry, $name === '' ? null : Str::limit($name, self::NAME_MAX, ''));
    }
}
