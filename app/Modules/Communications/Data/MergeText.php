<?php

namespace App\Modules\Communications\Data;

use Closure;

/**
 * A subject or text split into plain parts and merge tags (DES-0008 N11).
 *
 * The tags are the whole language: no conditions, loops or code. Values are
 * put in once and never read again, so a tag typed by a customer stays text.
 */
final readonly class MergeText
{
    private const string TAG = '/^\{\{\s*([a-z][a-z0-9_]*)\.([a-z][a-z0-9_]*)\s*(?:\|\s*"([^"{}\r\n]*)"\s*)?\}\}$/D';

    /**
     * @param  list<string|MergeTag>  $parts
     */
    private function __construct(private array $parts) {}

    /**
     * @throws MalformedMergeTag naming the first broken tag
     */
    public static function parse(string $text): self
    {
        $parts = [];

        foreach (preg_split('/(\{\{.*?\}\})/s', $text, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            $parts[] = $index % 2 === 1 ? self::tag($part) : self::plain($part);
        }

        return new self($parts);
    }

    /**
     * @return list<MergeTag>
     */
    public function tags(): array
    {
        return array_values(array_filter($this->parts, fn (string|MergeTag $part): bool => $part instanceof MergeTag));
    }

    /**
     * The text with every tag replaced.
     *
     * @param  Closure(MergeTag): string  $replace
     */
    public function fill(Closure $replace): string
    {
        return implode('', array_map(fn (string|MergeTag $part): string => $part instanceof MergeTag ? $replace($part) : $part, $this->parts));
    }

    private static function tag(string $source): MergeTag
    {
        if (preg_match(self::TAG, $source, $match) !== 1) {
            throw new MalformedMergeTag($source);
        }

        return new MergeTag($source, $match[1], $match[2], $match[3] ?? '');
    }

    /**
     * What is left between tags may not hold an opening or closing without its pair.
     */
    private static function plain(string $text): string
    {
        if (preg_match('/\{\{.*|[^\r\n]*\}\}/', $text, $match) === 1) {
            throw new MalformedMergeTag($match[0]);
        }

        return $text;
    }
}
