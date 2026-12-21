<?php

namespace Tests\Feature\Modules\Platform\Fixtures\CustomFields;

use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\RecordType;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The record types the custom field tests use: service jobs and sites with
 * custom fields, and notes without. Call `setUp()` in `beforeEach()` and
 * `tearDown()` in `afterEach()`, so the test aliases do not outlive the test.
 */
final class CustomFieldFixtures
{
    /**
     * A registered record type that takes no custom fields.
     */
    public const string NOTE_ALIAS = 'testing.note';

    /**
     * @var array<string, class-string>
     */
    private static array $previousMorphMap = [];

    public static function setUp(): void
    {
        foreach (['testing_service_jobs' => true, 'testing_sites' => false] as $table => $softDeletes) {
            Schema::create($table, function (Blueprint $table) use ($softDeletes): void {
                $table->id();
                $table->string('name');
                $table->timestamps();

                if ($softDeletes) {
                    $table->foreignId('owner_id')->nullable();
                    $table->foreignId('team_id')->nullable();
                    $table->softDeletes();
                }
            });
        }

        self::$previousMorphMap = Relation::morphMap();

        Relation::morphMap([
            ServiceJob::ALIAS => ServiceJob::class,
            Site::ALIAS => Site::class,
        ]);

        app(RecordTypeRegistry::class)->register(
            new RecordType(ServiceJob::ALIAS, 'Service job', 'Service jobs', ServiceJob::class, customFields: true, tags: true, onDocuments: true),
            new RecordType(Site::ALIAS, 'Site', 'Sites', Site::class, customFields: true),
            new RecordType(self::NOTE_ALIAS, 'Note', 'Notes', Site::class),
        );
    }

    public static function tearDown(): void
    {
        Relation::morphMap(self::$previousMorphMap, false);
    }
}
