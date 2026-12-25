<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Data\MergeTag;
use App\Modules\Communications\Data\MergeText;
use App\Modules\Communications\Enums\MergeFieldType;
use Closure;
use Illuminate\Support\Str;

/**
 * Turns the Markdown of an email template into its HTML and plain-text parts
 * (DES-0008 N11).
 *
 * The Markdown is converted while a marker stands for every tag; the escaped
 * values come in afterwards. So a customer whose name holds Markdown, HTML or
 * a tag changes nothing but the name. HTML in the template itself is shown
 * as text.
 */
class EmailBody
{
    /**
     * @param  Closure(MergeTag): string  $value  The value as plain text
     * @param  Closure(MergeTag): MergeFieldType  $type
     */
    public function html(MergeText $body, Closure $value, Closure $type): string
    {
        $prefix = 'M'.bin2hex(random_bytes(8)).'N';
        $tags = [];

        $markdown = $body->fill(function (MergeTag $tag) use (&$tags, $prefix): string {
            $tags[] = $tag;

            return $prefix.array_key_last($tags).'E';
        });

        $html = Str::markdown($markdown, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            // A single line break in the editor is a line break in the email.
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        $fill = fn (string $part, Closure $write): string => (string) preg_replace_callback(
            "/{$prefix}(\d+)E/",
            fn (array $match): string => $write($value($tags[(int) $match[1]]), $type($tags[(int) $match[1]]), $match[0] === $part),
            $part,
        );

        $insideLink = false;
        $filled = '';

        // CommonMark escapes `>` inside attributes, so this splits exactly at the tags.
        foreach (preg_split('/(<[^>]*>)/', $html, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            if ($index % 2 === 0) {
                $filled .= $fill($part, fn (string $text, MergeFieldType $type): string => $type === MergeFieldType::Url && ! $insideLink ? $this->link($text) : nl2br(e($text), false));

                continue;
            }

            $insideLink = str_starts_with($part, '<a ') || ($insideLink && $part !== '</a>');

            $filled .= preg_replace_callback(
                '/="([^"]*)"/',
                fn (array $match): string => '="'.$fill($match[1], $this->attribute(...)).'"',
                $part,
            );
        }

        return $filled;
    }

    /**
     * The Markdown as people read it: links as "label: address", without the
     * marks for bold and headings.
     *
     * @param  Closure(MergeTag): string  $value
     */
    public function text(MergeText $body, Closure $value): string
    {
        $plain = preg_replace(
            ['/!?\[([^\[\]]+)\]\(\s*((?:\{\{.*?\}\}|[^()\s])+)\s*\)/', '/\*\*(.+?)\*\*/', '/^#{1,6}[ \t]+/m'],
            ['$1: $2', '$1', ''],
            $body->fill(fn (MergeTag $tag): string => $tag->source),
        );

        return trim(MergeText::parse((string) $plain)->fill($value));
    }

    private function link(string $address): string
    {
        return $this->isWebAddress($address) ? '<a href="'.e($address).'">'.e($address).'</a>' : e($address);
    }

    /**
     * A web address may be the whole target of a link. Any other value is
     * encoded, so it can fill a part of an address but not start one.
     */
    private function attribute(string $value, MergeFieldType $type, bool $isWhole): string
    {
        return $type === MergeFieldType::Url && $isWhole && $this->isWebAddress($value) ? e($value) : rawurlencode($value);
    }

    private function isWebAddress(string $value): bool
    {
        return preg_match('~^https?://[^\s]+$~iD', $value) === 1;
    }
}
