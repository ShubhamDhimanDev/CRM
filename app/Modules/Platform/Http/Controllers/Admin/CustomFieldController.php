<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\ArchiveCustomField;
use App\Modules\Platform\Actions\CreateCustomField;
use App\Modules\Platform\Actions\ReorderCustomFields;
use App\Modules\Platform\Actions\RestoreCustomField;
use App\Modules\Platform\Actions\UpdateCustomField;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Http\Requests\Admin\ReorderCustomFieldsRequest;
use App\Modules\Platform\Http\Requests\Admin\StoreCustomFieldRequest;
use App\Modules\Platform\Http\Requests\Admin\UpdateCustomFieldRequest;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Queries\CustomFieldList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The custom fields page (DES-0005, TASK-0030): the fields of one record
 * type, and adding, changing, reordering, archiving and restoring them. The
 * routes authorise `platform.custom_field.update`; the Actions validate and
 * audit every change.
 */
class CustomFieldController extends Controller
{
    /**
     * Without a record type it shows the first one that takes custom fields.
     */
    public function index(CustomFieldList $list, RecordTypeRegistry $recordTypes, ?string $entity = null): Response
    {
        if ($entity !== null) {
            $this->ensureTakesCustomFields($recordTypes, $entity);
        }

        $entity ??= array_key_first($recordTypes->withCustomFields());

        return Inertia::render('platform/admin/custom-fields', [
            'recordTypes' => $list->recordTypes(),
            'activeType' => $entity,
            'fields' => $entity === null ? [] : $list->fieldsOf($entity),
            'fieldTypes' => $list->fieldTypes(),
        ]);
    }

    public function store(StoreCustomFieldRequest $request, RecordTypeRegistry $recordTypes, CreateCustomField $createCustomField, string $entity): RedirectResponse
    {
        $this->ensureTakesCustomFields($recordTypes, $entity);

        $field = $createCustomField->handle($this->actor($request), $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':field added.', ['field' => $field->label])]);

        return back();
    }

    public function update(UpdateCustomFieldRequest $request, CustomField $customField, UpdateCustomField $updateCustomField): RedirectResponse
    {
        $field = $updateCustomField->handle($this->actor($request), $customField, $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':field saved.', ['field' => $field->label])]);

        return back();
    }

    public function reorder(ReorderCustomFieldsRequest $request, RecordTypeRegistry $recordTypes, ReorderCustomFields $reorderCustomFields, string $entity): RedirectResponse
    {
        $this->ensureTakesCustomFields($recordTypes, $entity);

        $reorderCustomFields->handle($this->actor($request), $entity, $request->fieldIds());

        return back();
    }

    /**
     * Fields are archived, never deleted; their values stay (DES-0005 C4).
     */
    public function archive(Request $request, CustomField $customField, ArchiveCustomField $archiveCustomField): RedirectResponse
    {
        $field = $archiveCustomField->handle($this->actor($request), $customField);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':field archived.', ['field' => $field->label])]);

        return back();
    }

    public function restore(Request $request, CustomField $customField, RestoreCustomField $restoreCustomField): RedirectResponse
    {
        $field = $restoreCustomField->handle($this->actor($request), $customField);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':field restored.', ['field' => $field->label])]);

        return back();
    }

    private function ensureTakesCustomFields(RecordTypeRegistry $recordTypes, string $entity): void
    {
        abort_unless($recordTypes->supportsCustomFields($entity), 404);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
