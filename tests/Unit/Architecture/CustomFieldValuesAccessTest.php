<?php

use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Modules\Platform\Queries\CustomFieldDefinitions;

/*
|--------------------------------------------------------------------------
| Custom field values (DES-0005 "Writes")
|--------------------------------------------------------------------------
|
| Values are validated, written and audited by SaveCustomFieldValues only,
| and read through HasCustomFields and the CustomFields reader, so no module
| writes the shared value tables behind the type and audit rules.
|
*/

arch('custom field value rows are used only by the writer, the model trait and the reader', function () {
    expect([CustomFieldValue::class, CustomFieldMultiValue::class])->toOnlyBeUsedIn([
        SaveCustomFieldValues::class,
        HasCustomFields::class,
        CustomFieldDefinitions::class,
        PlatformServiceProvider::class,
        CustomFieldValue::class,
        CustomFieldMultiValue::class,
    ]);
});
