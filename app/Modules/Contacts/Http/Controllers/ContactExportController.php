<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Queries\ContactList;
use App\Modules\Platform\Actions\ExportList;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The contacts list as a CSV file (TASK-0066). `ExportList` checks the list's
 * export permission.
 */
class ContactExportController extends Controller
{
    public function __invoke(Request $request, ExportList $exportList): Response
    {
        return $exportList->handle($request, ContactList::KEY);
    }
}
