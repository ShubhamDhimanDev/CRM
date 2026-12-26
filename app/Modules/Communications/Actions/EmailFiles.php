<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The files of an email until it was sent from the mailbox and read back;
 * from then on they are in the mailbox only (DES-0012 question 4). They lie
 * on the private disk under names of the CRM's own.
 */
class EmailFiles
{
    private const string FOLDER = 'emails';

    private const int NAME_MAX = 150;

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{id: string, name: string, type: string, size: int, content_id: null, path: string}>
     *
     * @throws RuntimeException when a file cannot be written
     */
    public function store(array $files): array
    {
        $folder = self::FOLDER.'/'.Str::uuid()->toString();
        $stored = [];

        foreach ($files as $index => $file) {
            $path = $file->storeAs($folder, (string) $index, ['disk' => StoreDocument::DISK]);

            if ($path === false) {
                $this->delete($stored);

                throw new RuntimeException('An attachment could not be stored.');
            }

            $stored[] = [
                'id' => (string) $index,
                'name' => $this->name($file->getClientOriginalName()),
                'type' => $file->getMimeType() ?? 'application/octet-stream',
                'size' => (int) $file->getSize(),
                'content_id' => null,
                'path' => $path,
            ];
        }

        return $stored;
    }

    /**
     * Those the CRM still keeps itself.
     *
     * @param  list<array{name: string, path?: string, ...}>  $files
     * @return list<MessageAttachment>
     */
    public function kept(array $files): array
    {
        $kept = [];

        foreach ($files as $file) {
            if (isset($file['path'])) {
                $kept[] = new MessageAttachment($file['path'], $file['name']);
            }
        }

        return $kept;
    }

    /**
     * @param  list<array{name: string, path?: string, ...}>  $files
     */
    public function delete(array $files): void
    {
        $disk = Storage::disk(StoreDocument::DISK);

        foreach ($this->kept($files) as $file) {
            $disk->delete($file->path);

            if ($disk->files(dirname($file->path)) === []) {
                $disk->deleteDirectory(dirname($file->path));
            }
        }
    }

    /**
     * Without control characters and paths, and with its ending kept.
     */
    private function name(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name));
        $ending = pathinfo($name, PATHINFO_EXTENSION);

        if (mb_strlen($name) > self::NAME_MAX) {
            $name = mb_substr($name, 0, self::NAME_MAX - 21).'.'.mb_substr($ending, 0, 20);
        }

        return $name === '' ? __('File') : $name;
    }
}
