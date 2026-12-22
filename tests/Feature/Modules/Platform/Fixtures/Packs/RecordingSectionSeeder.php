<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Packs;

use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\PlatformModule;
use Throwable;

/**
 * A seeder for the test pack's `testing_records` section, which no module
 * seeds. It keeps the install answers it was given, or fails on request.
 */
final class RecordingSectionSeeder implements PackSectionSeeder
{
    /**
     * @var list<array<string, mixed>>
     */
    public static array $answers = [];

    public static ?Throwable $failure = null;

    public static function reset(): void
    {
        self::$answers = [];
        self::$failure = null;
    }

    public static function section(): string
    {
        return 'testing_records';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return ['label' => ['required', 'string']];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        return null;
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        if (self::$failure !== null) {
            throw self::$failure;
        }

        self::$answers[] = $context->answers;

        return new SeededRecord;
    }
}
