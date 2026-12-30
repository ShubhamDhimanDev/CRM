<?php

namespace App\Modules\Communications\Http\Requests;

use App\Modules\Communications\Actions\SaveEmailCampaign;
use App\Modules\Communications\Data\EmailCampaignData;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The draft of an email campaign. `SaveEmailCampaign` checks the text and the
 * filters.
 */
class EmailCampaignRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.SaveEmailCampaign::NAME_MAX],
            'subject' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'filters' => ['nullable', 'array', 'list', 'max:'.ListQuery::MAX_FILTERS],
        ];
    }

    public function campaignData(): EmailCampaignData
    {
        return new EmailCampaignData(
            name: $this->string('name')->toString(),
            subject: $this->string('subject')->toString(),
            body: $this->string('body')->toString(),
            filters: $this->array('filters'),
        );
    }
}
