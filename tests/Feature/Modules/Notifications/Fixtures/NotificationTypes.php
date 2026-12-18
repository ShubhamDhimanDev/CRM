<?php

namespace Tests\Feature\Modules\Notifications\Fixtures;

use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;

/**
 * Notification types of the Platform fixture modules: Ledger (on) and
 * Insights (off). Register the fixture modules first (`registerFixtureModules()`).
 */
final class NotificationTypes
{
    /**
     * In-app, mail and push; mail on by default, push off.
     */
    public const string ENTRY_POSTED = 'ledger.entry_posted';

    /**
     * In-app and mail; mail mandatory.
     */
    public const string SECURITY_NOTICE = 'ledger.security_notice';

    /**
     * Mail only, on by default.
     */
    public const string DAILY_SUMMARY = 'ledger.daily_summary';

    /**
     * In-app and mail of the disabled Insights module.
     */
    public const string REPORT_READY = 'insights.report_ready';

    public static function register(): NotificationTypeRegistry
    {
        $types = app(NotificationTypeRegistry::class);

        $types->register(
            new NotificationType(
                key: self::ENTRY_POSTED,
                label: 'Entry posted',
                description: 'When an entry is posted to your ledger.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail],
            ),
            new NotificationType(
                key: self::SECURITY_NOTICE,
                label: 'Security notice',
                description: 'When something changes that affects your account.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                mandatory: [NotificationChannel::Mail],
            ),
            new NotificationType(
                key: self::DAILY_SUMMARY,
                label: 'Daily summary',
                description: 'Every morning.',
                channels: [NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ),
            new NotificationType(
                key: self::REPORT_READY,
                label: 'Report ready',
                description: 'When a report you asked for is ready.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ),
        );

        return $types;
    }
}
