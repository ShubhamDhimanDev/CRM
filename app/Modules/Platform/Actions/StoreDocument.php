<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\RenderedDocument;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Keeps the PDF of a sent or issued document on the private disk (DES-0009
 * "PDF documents") as
 * `documents/<module>/<year>/<document>-<record id>-<number>.pdf`. The file
 * has no public address: a controller that authorised the reader, or checked
 * their link, streams it. Storing the same document again replaces its file.
 */
class StoreDocument
{
    public const string DISK = 'local';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return string The path to keep on the record
     *
     * @throws RuntimeException when the file cannot be written
     */
    public function handle(RenderedDocument $document): string
    {
        [$module, $name] = explode('.', $document->key, 2);
        $year = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->format('Y');
        $path = "documents/{$module}/{$year}/{$name}-{$document->recordId}-{$document->fileName()}";

        if (! Storage::disk(self::DISK)->put($path, $document->contents)) {
            throw new RuntimeException("The document [{$path}] could not be stored.");
        }

        return $path;
    }
}
