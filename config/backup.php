<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Automatic Daily Backup
    |--------------------------------------------------------------------------
    |
    | When enabled, the first request of each day creates a backup of the
    | database and all photos after its response has been sent.
    |
    */

    'auto' => (bool) env('BACKUP_AUTO', true),

    /*
    |--------------------------------------------------------------------------
    | Backup Folder
    |--------------------------------------------------------------------------
    |
    | Point this to another drive or a synced folder so the backups survive
    | a broken disk.
    |
    */

    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    /*
    |--------------------------------------------------------------------------
    | Days To Keep
    |--------------------------------------------------------------------------
    |
    | Backups are kept for this many of the most recent backup days.
    |
    */

    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 7),

];
