<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\BackupReason;
use Carbon\CarbonImmutable;

/**
 * One backup in the backup folder (TASK-0200). The time is part of the file
 * name; the rest is in a small JSON file beside it and is null without that.
 */
final readonly class BackupFile
{
    private const string NAME_FORMAT = '\c\r\m-Ymd-His';

    public function __construct(
        public string $path,
        public CarbonImmutable $createdAt,
        public int $size,
        public ?BackupReason $reason = null,
        public ?string $version = null,
        public ?bool $isEncrypted = null,
        public bool $isCopiedOffServer = false,
    ) {}

    public static function nameAt(CarbonImmutable $time): string
    {
        return $time->utc()->format(self::NAME_FORMAT).'.zip';
    }

    /**
     * The time in a backup's file name, or null for any other file.
     */
    public static function timeOf(string $name): ?CarbonImmutable
    {
        if (preg_match('/^crm-(\d{8}-\d{6})\.zip$/', $name, $match) !== 1) {
            return null;
        }

        $time = CarbonImmutable::createFromFormat('Ymd-His', $match[1], 'UTC');

        return $time instanceof CarbonImmutable && self::nameAt($time) === $name ? $time : null;
    }

    public function name(): string
    {
        return basename($this->path);
    }
}
