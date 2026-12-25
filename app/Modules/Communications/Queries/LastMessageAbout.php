<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Models\CustomerMessage;
use Illuminate\Database\Eloquent\Model;

/**
 * The newest message sent for a record, such as a quote, for the page that
 * shows whether it reached the customer. The caller authorises viewing the
 * record. An automated message counts too.
 */
class LastMessageAbout
{
    /**
     * @param  string|null  $template  Only messages of this template
     */
    public function find(Model $record, ?string $template = null): ?CustomerMessage
    {
        return CustomerMessage::query()
            ->where('about_type', $record->getMorphClass())
            ->where('about_id', $record->getKey())
            ->when($template !== null, fn ($query) => $query->where('template_key', $template))
            ->latest('id')
            ->first();
    }
}
