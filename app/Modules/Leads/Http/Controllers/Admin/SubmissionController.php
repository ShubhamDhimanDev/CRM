<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Leads\Queries\SubmissionList;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The inbound log admin page (DES-0007 "Leads", #7, TASK-0077). The route
 * requires `leads.submission.view`.
 */
class SubmissionController extends Controller
{
    public function index(Request $request, ListQuery $listQuery): Response
    {
        return Inertia::render('leads/admin/submissions', $listQuery->page($request, SubmissionList::KEY));
    }
}
