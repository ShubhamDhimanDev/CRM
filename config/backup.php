<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Time of the daily backup
    |--------------------------------------------------------------------------
    |
    | HH:MM in UTC, best at night where the business is. Empty switches the
    | daily backup off. The scheduler of the server must be running.
    |
    */

    'time' => env('BACKUP_TIME', '02:15'),

    /*
    |--------------------------------------------------------------------------
    | Folder
    |--------------------------------------------------------------------------
    |
    | Where the backups are kept on the server. Never a folder the web server
    | or a filesystem disk hands out; a backup into one is refused.
    |
    */

    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    /*
    |--------------------------------------------------------------------------
    | Password
    |--------------------------------------------------------------------------
    |
    | Encrypts the backups (AES-256). Copies off the server need it. Keep it
    | outside the server too: without it nobody can open a backup.
    |
    */

    'password' => env('BACKUP_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Copies off the server
    |--------------------------------------------------------------------------
    |
    | Normally a storage is connected under Admin, Connections, and this stays
    | empty. A filesystem disk (config/filesystems.php) named here is used
    | instead, also on a new server that has no connections yet. It must be used
    | for nothing else.
    |
    */

    'disk' => env('BACKUP_DISK') ?: null,

    /*
    |--------------------------------------------------------------------------
    | How long backups are kept
    |--------------------------------------------------------------------------
    |
    | Every backup for the first days, then the newest of each day, then the
    | newest of each week. The newest backup always stays.
    |
    */

    'keep' => [
        'all_days' => 2,
        'daily_days' => 14,
        'weekly_weeks' => 8,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database programs
    |--------------------------------------------------------------------------
    |
    | The programs of the database that write and read a dump. Null looks for
    | mariadb-dump and mariadb, or mysqldump and mysql.
    |
    */

    'dump_binary' => env('BACKUP_DUMP_BINARY') ?: null,

    'client_binary' => env('BACKUP_CLIENT_BINARY') ?: null,

];
