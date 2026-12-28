<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Data\JsonContent;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps an `array` attribute clean when it is set to the content it already
 * has, whatever the order of the keys (see `JsonContent`). Without it, saving
 * such a model unchanged counts as a change on MySQL and is audited. For
 * models that are saved from a form and have JSON objects.
 *
 * @mixin Model
 */
trait ComparesJsonContent
{
    /**
     * @param  string  $key
     */
    public function originalIsEquivalent($key): bool
    {
        if (parent::originalIsEquivalent($key)) {
            return true;
        }

        return $this->hasCast($key, 'array')
            && isset($this->original[$key], $this->attributes[$key])
            && JsonContent::same($this->fromJson($this->original[$key]), $this->fromJson($this->attributes[$key]));
    }
}
