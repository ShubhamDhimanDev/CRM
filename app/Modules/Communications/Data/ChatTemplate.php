<?php

namespace App\Modules\Communications\Data;

/**
 * A text the provider of a messaging app approved (DES-0036 "Templates").
 * `body` has the places to fill in as `{{1}}`, `{{2}}` and so on.
 */
final readonly class ChatTemplate
{
    /**
     * @param  int  $valueCount  How many places the text has
     */
    public function __construct(
        public string $name,
        public string $language,
        public string $body,
        public int $valueCount = 0,
    ) {}

    /**
     * The text with the places filled in.
     *
     * @param  list<string>  $values
     */
    public function textWith(array $values): string
    {
        $places = [];

        foreach ($values as $index => $value) {
            $places['{{'.($index + 1).'}}'] = $value;
        }

        return strtr($this->body, $places);
    }
}
