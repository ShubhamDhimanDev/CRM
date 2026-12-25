<?php

namespace App\Modules\Pipelines\Actions;

use Illuminate\Validation\ValidationException;

/**
 * What the lost-reason Actions share (DES-0007 "Pipelines", #35): the label
 * check.
 */
class LostReasonRules
{
    public const int LABEL_MAX = 100;

    /**
     * @throws ValidationException keyed `label`
     */
    public function label(string $label): string
    {
        $label = trim($label);

        if ($label === '' || mb_strlen($label) > self::LABEL_MAX) {
            throw ValidationException::withMessages(['label' => __('Enter a reason of at most :max characters.', ['max' => self::LABEL_MAX])]);
        }

        return $label;
    }
}
