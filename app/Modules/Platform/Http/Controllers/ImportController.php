<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\FinishImport;
use App\Modules\Platform\Actions\StartImport;
use App\Modules\Platform\Actions\UploadImport;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Http\Requests\StartImportRequest;
use App\Modules\Platform\Http\Requests\StoreImportRequest;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Platform\Queries\ImportPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * CSV imports (DES-0007 "Importers", #14, TASK-0065): upload a file, map its
 * columns, start it and follow it. Each importer has its own permission, and
 * a run is there only for the user who started it. The pages are TASK-0081.
 */
class ImportController extends Controller
{
    private const int RECENT_RUNS = 20;

    public function __construct(private readonly ImporterRegistry $importers) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $importers = $this->importers->forUser($user);
        abort_if($importers === [], 403);

        $labels = [];

        foreach ($importers as $importer) {
            $labels[$importer->key()] = $importer->label();
        }

        return Inertia::render('imports/index', [
            'importers' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($labels), $labels),
            'selected' => isset($labels[$request->string('importer')->toString()]) ? $request->string('importer')->toString() : array_key_first($labels),
            'limits' => ['megabytes' => intdiv(StoreImportRequest::MAX_KILOBYTES, 1024), 'rows' => UploadImport::MAX_ROWS],
            'runs' => array_values(ImportRun::query()
                ->where('started_by', $user->id)
                ->whereIn('importer', array_keys($labels))
                ->latest('id')
                ->limit(self::RECENT_RUNS)
                ->get()
                ->map(fn (ImportRun $run): array => $this->summary($run, $labels[$run->importer]))
                ->all()),
        ]);
    }

    public function store(StoreImportRequest $request, UploadImport $uploadImport): RedirectResponse
    {
        $user = $this->user($request);
        $importer = $this->importers->getFor($user, $request->string('importer')->toString());
        abort_if($importer === null, 403);

        return to_route('platform.imports.show', $uploadImport->handle($user, $importer, $request->upload()));
    }

    public function show(Request $request, ImportRun $importRun, ImportPreview $preview): Response
    {
        $importer = $this->importerOf($request, $importRun);
        $isMapping = $importRun->status === ImportRunStatus::Mapping && $importRun->hasFile();

        return Inertia::render('imports/show', [
            'run' => $this->summary($importRun, $importer->label()),
            'setup' => $isMapping ? [
                'preview' => $preview->handle($importRun, $importer),
                'fields' => $importer->fields($importRun->starter),
                'identifyingFields' => $importer->identifyingFields(),
                'options' => $importer->options(),
            ] : null,
        ]);
    }

    public function start(StartImportRequest $request, ImportRun $importRun, StartImport $startImport): RedirectResponse
    {
        $importer = $this->importerOf($request, $importRun);
        $startImport->handle($importRun, $importer, (array) $request->validated('mapping'), (array) $request->validated('options', []));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The import has started. You get a notification when it is finished.')]);

        return to_route('platform.imports.show', $importRun);
    }

    public function resume(Request $request, ImportRun $importRun, StartImport $startImport): RedirectResponse
    {
        $this->importerOf($request, $importRun);
        $startImport->resume($importRun);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The import goes on where it stopped.')]);

        return to_route('platform.imports.show', $importRun);
    }

    public function cancel(Request $request, ImportRun $importRun, FinishImport $finishImport): RedirectResponse
    {
        $this->importerOf($request, $importRun);

        Inertia::flash('toast', $finishImport->handle($importRun, ImportRunStatus::Cancelled)
            ? ['type' => 'success', 'message' => __('The import was cancelled. Rows that were already imported stay.')]
            : ['type' => 'info', 'message' => __('This import had already ended.')]);

        return to_route('platform.imports.show', $importRun);
    }

    /**
     * The report, through the signed link of the run.
     */
    public function report(Request $request, ImportRun $importRun): HttpResponse
    {
        $this->importerOf($request, $importRun);
        $disk = Storage::disk(ImportRun::DISK);
        $path = (string) $importRun->report_path;
        abort_unless($importRun->hasReport() && $disk->exists($path), 404);

        // Opened from the notifications page: the browser has to fetch the file itself.
        if ($request->header('X-Inertia') !== null) {
            return Inertia::location($request->fullUrl());
        }

        return $disk->download($path, 'import-report-'.$importRun->id.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The importer of the user's own run, while they may use it.
     */
    private function importerOf(Request $request, ImportRun $run): Importer
    {
        $user = $this->user($request);
        abort_unless($run->started_by === $user->id, 404);

        return $this->importers->getFor($user, $run->importer) ?? abort(403);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ImportRun $run, string $importerLabel): array
    {
        return [
            'id' => $run->id,
            'importer' => $importerLabel,
            'fileName' => $run->original_filename,
            'status' => ['value' => $run->status->value, 'label' => __($run->status->label())],
            'isOpen' => $run->isOpen(),
            'canResume' => $run->status === ImportRunStatus::Failed && $run->hasFile(),
            'failureReason' => $run->failure_reason,
            'counts' => [
                'total' => $run->total_rows,
                'processed' => $run->processed_rows,
                'created' => $run->created_count,
                'updated' => $run->updated_count,
                'rejected' => $run->rejected_count,
            ],
            'reportUrl' => $run->hasReport() ? $run->reportUrl() : null,
            'createdAt' => $run->created_at?->toIso8601String(),
            'finishedAt' => $run->finished_at?->toIso8601String(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
