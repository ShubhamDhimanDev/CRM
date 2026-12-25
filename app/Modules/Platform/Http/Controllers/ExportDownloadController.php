<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Models\ExportRun;
use App\Modules\Platform\Queries\ListExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The file of a queued export (TASK-0066), for the user who asked for it
 * while they may still export the list. The route checks the signature.
 */
class ExportDownloadController extends Controller
{
    public function __invoke(Request $request, ExportRun $exportRun, ListExport $listExport): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $exportRun->requested_by === $user->id && $exportRun->isDownloadable(), 404);
        abort_unless($listExport->isAllowed($user, $exportRun->exporter), 403);

        // Opened from the notifications page: the browser has to fetch the file itself.
        if ($request->header('X-Inertia') !== null) {
            return Inertia::location($request->fullUrl());
        }

        $disk = Storage::disk(ExportRun::DISK);
        $path = (string) $exportRun->file_path;
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $listExport->fileName($exportRun->exporter, $exportRun->finished_at), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
