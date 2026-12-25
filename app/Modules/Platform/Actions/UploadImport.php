<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Platform\Queries\ImportFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Stores an uploaded CSV file on the private disk and opens an import for
 * it, which waits for its columns to be mapped (DES-0007 "Importers", #14).
 * The caller checks that the user may use the importer.
 */
class UploadImport
{
    public const int MAX_ROWS = 50000;

    public const int MAX_COLUMNS = 200;

    public function __construct(private readonly ImportFile $file) {}

    /**
     * @throws ValidationException keyed `file`
     */
    public function handle(User $user, Importer $importer, UploadedFile $upload): ImportRun
    {
        $disk = Storage::disk(ImportRun::DISK);
        $path = $disk->putFileAs('imports', $upload, Str::uuid()->toString().'.csv');

        if (! is_string($path)) {
            throw new RuntimeException('The import file cannot be stored.');
        }

        try {
            return ImportRun::query()->create([
                'importer' => $importer->key(),
                'status' => ImportRunStatus::Mapping,
                'file_path' => $path,
                'original_filename' => Str::limit($upload->getClientOriginalName(), 255, ''),
                'total_rows' => $this->countRows($path),
                'started_by' => $user->id,
            ]);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }
    }

    /**
     * @throws ValidationException keyed `file`
     */
    private function countRows(string $path): int
    {
        if (! $this->file->isText($path)) {
            throw $this->refusal(__('This is not a CSV file. In Excel, save it as "CSV UTF-8".'));
        }

        if (count($this->file->headers($path)) > self::MAX_COLUMNS) {
            throw $this->refusal(__('The file can have at most :max columns.', ['max' => self::MAX_COLUMNS]));
        }

        $rows = $this->file->rows($path)->take(self::MAX_ROWS + 1)->count();

        return match (true) {
            $rows === 0 => throw $this->refusal(__('The file has no rows under the column names.')),
            $rows > self::MAX_ROWS => throw $this->refusal(__('The file can have at most :max rows. Split it into smaller files.', ['max' => number_format(self::MAX_ROWS)])),
            default => $rows,
        };
    }

    private function refusal(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
