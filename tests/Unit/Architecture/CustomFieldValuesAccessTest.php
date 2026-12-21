<?php

use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Modules\Platform\Queries\CustomFieldDefinitions;
use App\Modules\Platform\Queries\CustomFieldQuery;

/*
|--------------------------------------------------------------------------
| Custom field values (DES-0005 "Writes")
|--------------------------------------------------------------------------
|
| Values are validated, written and audited by SaveCustomFieldValues only,
| and read through HasCustomFields, the CustomFields reader and the filter
| and sort helper, so no module writes the shared value tables behind the
| type and audit rules.
|
*/

arch('custom field value rows are used only by the writer, the model trait, the reader and the query helper', function () {
    expect([CustomFieldValue::class, CustomFieldMultiValue::class])->toOnlyBeUsedIn([
        SaveCustomFieldValues::class,
        HasCustomFields::class,
        CustomFieldDefinitions::class,
        CustomFieldQuery::class,
        PlatformServiceProvider::class,
        CustomFieldValue::class,
        CustomFieldMultiValue::class,
    ]);
});
