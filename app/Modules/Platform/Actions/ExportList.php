<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers a list's export route (DES-0007 "Exporters", A1), such as
 * `POST /deals/export`, which takes what the list's address takes: `filters`,
 * `sort`, `columns`, `search` and `view`.
 *
 * Up to `DIRECT_ROWS` rows are the answer itself, a CSV file. A larger list
 * is written by a worker, and the user goes back to the list with a message;
 * a notification comes when the file is ready. The browser has to send an
 * ordinary form, because an Inertia visit cannot take a file.
 */
class ExportList
{
    public const int DIRECT_ROWS = 1000;

    public function __construct(
        private readonly ListRegistry $lists,
        private readonly ListQuery $listQuery,
        private readonly ListExport $listExport,
        private readonly QueueListExport $queueListExport,
        private readonly RecordListExport $recordListExport,
    ) {}

    /**
     * @throws ValidationException when the request names something the list does not have
     */
    public function handle(Request $request, string $listKey): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->listExport->isAllowed($user, $listKey), 403);

        $schema = $this->lists->schemaFor($listKey, $user);
        $view = $this->listQuery->openView($request->input('view'), $user, $listKey);
        $state = $this->listQuery->resolve($schema, $request->all(), $view)->state;
        $count = $this->listExport->count($schema, $state, $user);

        if ($count > self::DIRECT_ROWS) {
            $this->queueListExport->handle($user, $listKey, $state);

            $message = __('The file will have about :count rows. You get a notification when it is ready to download.', ['count' => $count]);

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], Response::HTTP_ACCEPTED);
            }

            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

            return back();
        }

        // Written in full first, so that an error is an error page and not half a file.
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('The export file cannot be written.');
        }

        $rows = $this->listExport->write($stream, $schema, $state, $user);
        $this->recordListExport->handle($user, $listKey, $state, $rows);
        rewind($stream);

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, $this->listExport->fileName($listKey), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
