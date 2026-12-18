<?php

namespace App\Modules\Notifications\Actions;

use App\Models\User;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Notifications\StaffNotification;
use App\Modules\Notifications\Queries\NotificationPreferences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Sends a staff notification of a registered type to users (DES-0008
 * "Staff notifications", DES-0001 "Staff alerts").
 *
 * Steps:
 *
 * 1. Skip everything when the type's module is disabled (ADR-0009 section 5).
 * 2. With an idempotency key, skip everything when the type and key were
 *    used in the last 24 hours (cache lock `notify:{type}:{key}`), so a
 *    retried job or a re-delivered event never alerts twice (DES-0008 N4).
 *    The lock is released again when the caller's transaction rolls back
 *    (its queued notifications are discarded then) or when sending throws,
 *    so the retry sends.
 * 3. Drop deactivated users and, when the data names a subject, users who
 *    may not `view` it (the subject's policy; Owners pass). A subject with
 *    no policy and no `view` ability reaches only the Owner; that is logged
 *    as a warning, because it usually means a module forgot its policy.
 * 4. Resolve each user's channels from the type's defaults and their stored
 *    preferences (in-app always on, mandatory channels always on) and queue
 *    one `StaffNotification` per user on `notifications`, after commit.
 *    Users left with no channel get nothing.
 */
class NotifyUsers
{
    /**
     * How long an idempotency key blocks a repeat, in seconds.
     */
    public const int IDEMPOTENCY_SECONDS = 86400;

    public function __construct(
        private readonly NotificationTypeRegistry $types,
        private readonly NotificationChannelRegistry $channels,
        private readonly NotificationPreferences $preferences,
    ) {}

    /**
     * @param  iterable<User>  $users
     * @return int The number of users a notification was queued for
     *
     * @throws InvalidArgumentException when the type is not registered
     */
    public function handle(string $typeKey, iterable $users, NotificationData $data, ?string $idempotencyKey = null): int
    {
        $type = $this->types->get($typeKey) ?? throw new InvalidArgumentException("Notification type [{$typeKey}] is not registered.");

        if (! $this->types->isActive($typeKey)) {
            return 0;
        }

        $lock = null;

        if ($idempotencyKey !== null) {
            $lock = Cache::lock("notify:{$type->key}:{$idempotencyKey}", self::IDEMPOTENCY_SECONDS);

            if (! $lock->get()) {
                return 0;
            }

            DB::afterRollBack(fn () => $lock->release());
        }

        try {
            return $this->send($type, $users, $data);
        } catch (Throwable $exception) {
            $lock?->release();

            throw $exception;
        }
    }

    /**
     * Queues the notification for every recipient that has a channel left.
     *
     * @param  iterable<User>  $users
     */
    private function send(NotificationType $type, iterable $users, NotificationData $data): int
    {
        $recipients = $this->recipients($users, $data);

        if ($recipients === []) {
            return 0;
        }

        $payload = $data->toArray();
        $channelsByUser = $this->preferences->channelsFor($type, array_keys($recipients));
        $sent = 0;

        foreach ($recipients as $userId => $user) {
            $drivers = array_values(array_filter(array_map(
                fn (NotificationChannel $channel): ?string => $this->channels->driverFor($channel),
                $channelsByUser[$userId] ?? [],
            )));

            if ($drivers === []) {
                continue;
            }

            $user->notify(new StaffNotification($type->key, $payload, $drivers));
            $sent++;
        }

        return $sent;
    }

    /**
     * Active users who may view the subject, keyed by id, each once.
     *
     * @param  iterable<User>  $users
     * @return array<int, User>
     */
    private function recipients(iterable $users, NotificationData $data): array
    {
        $recipients = [];

        if ($data->subject !== null) {
            $this->warnWhenUnguarded($data->subject);
        }

        foreach ($users as $user) {
            if ($user->deactivated_at !== null || array_key_exists($user->id, $recipients)) {
                continue;
            }

            if ($data->subject !== null && Gate::forUser($user)->denies('view', $data->subject)) {
                continue;
            }

            $recipients[$user->id] = $user;
        }

        return $recipients;
    }

    /**
     * Logs a warning when nothing decides who may view the subject: no
     * policy for its class and no `view` gate ability. Only the Owner
     * receives such a notification.
     */
    private function warnWhenUnguarded(Model $subject): void
    {
        if (Gate::getPolicyFor($subject) !== null || Gate::has('view')) {
            return;
        }

        Log::warning('A staff notification names a subject that has no policy, so only the Owner receives it.', [
            'subject_type' => $subject->getMorphClass(),
            'subject_class' => $subject::class,
        ]);
    }
}
