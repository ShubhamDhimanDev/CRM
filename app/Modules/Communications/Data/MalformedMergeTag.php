<?php

namespace App\Modules\Communications\Data;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A template holds something that looks like a tag but is none.
 */
final class MalformedMergeTag extends InvalidArgumentException
{
    private const int SHOWN_LENGTH = 60;

    public function __construct(string $source)
    {
        parent::__construct(__('This tag is not written correctly: :tag Write it as {{ contact.first_name }} or {{ contact.first_name | "there" }}.', [
            'tag' => Str::limit(Str::squish($source), self::SHOWN_LENGTH),
        ]));
    }
}
