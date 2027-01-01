<?php

namespace App\Modules\Ai\Data;

use Carbon\CarbonImmutable;

/**
 * One thing that happened or was written, as the AI service reads it.
 */
final readonly class MaterialEntry
{
    /**
     * The longest text of one entry. Emails repeat the ones they answer below it.
     */
    private const int TEXT_MAX = 3000;

    /**
     * All entries together, some 15,000 tokens.
     */
    private const int TOTAL_MAX = 60_000;

    public function __construct(
        public CarbonImmutable $at,
        public string $what,
        public ?string $text = null,
    ) {}

    /**
     * The oldest first. When they are too long together, the oldest are left
     * out, which the text says.
     *
     * @param  list<self>  $entries
     */
    public static function write(array $entries, string $timezone): string
    {
        usort($entries, fn (self $a, self $b): int => $b->at <=> $a->at);
        $written = [];
        $length = 0;

        foreach ($entries as $entry) {
            $line = $entry->line($timezone);
            $length += mb_strlen($line);

            if ($length > self::TOTAL_MAX) {
                $written[] = '(Older entries are left out.)';

                break;
            }

            $written[] = $line;
        }

        return implode("\n\n", array_reverse($written));
    }

    private function line(string $timezone): string
    {
        $text = trim((string) $this->text);

        if (mb_strlen($text) > self::TEXT_MAX) {
            $text = mb_substr($text, 0, self::TEXT_MAX).' (cut off)';
        }

        return $this->at->setTimezone($timezone)->format('Y-m-d H:i').' '.$this->what.($text === '' ? '' : ":\n".$text);
    }
}
