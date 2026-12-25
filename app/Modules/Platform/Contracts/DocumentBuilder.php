<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\DocumentData;
use Illuminate\Database\Eloquent\Model;

/**
 * Gathers what one kind of document prints (DES-0009 "PDF documents").
 * Register the class in `DocumentRegistry`; its core view is
 * `resources/views/documents/<module>/<document>.blade.php`, which extends
 * `$layout`.
 */
interface DocumentBuilder
{
    /**
     * `<module-key>.<document>`, for example `billing.invoice`.
     */
    public static function key(): string;

    /**
     * Prints custom fields marked for documents with
     * `CustomFields::documentValues()` and the partial
     * `documents.partials.details`.
     */
    public function data(Model $record): DocumentData;
}
