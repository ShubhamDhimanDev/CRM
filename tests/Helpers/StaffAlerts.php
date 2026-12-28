<?php

use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * The staff alerts of one type that users have in the app, oldest first.
 *
 * @return Collection<int, DatabaseNotification>
 */
function staffAlerts(string $type): Collection
{
    return DatabaseNotification::query()->oldest()->get()
        ->filter(fn (DatabaseNotification $alert): bool => $alert->data['type_key'] === $type)
        ->values();
}

/**
 * The ids of the users who have an alert of the type, once for each alert.
 *
 * @return list<int>
 */
function alertedUsers(string $type): array
{
    return array_values(staffAlerts($type)->map(fn (DatabaseNotification $alert): int => (int) $alert->notifiable_id)->sort()->all());
}
