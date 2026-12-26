<?php

// The nightly backup of the whole site; see docs/BACKUPS.md.
return [
    // The folder with the programs mysqldump and mysql. Empty: they are looked for.
    'tools' => env('BACKUP_MYSQL_FOLDER') ?: null,

    // A folder on another disk or computer that gets a copy of every backup. Without it
    // the backups are lost together with this server.
    'second_place' => env('BACKUP_SECOND_PLACE') ?: null,

    // An empty database in which a backup is brought back every week, compared and removed again.
    'test_database' => env('BACKUP_TEST_DATABASE') ?: null,

    // Every backup of the last days, then the first one of each week.
    'keep_days' => 14,
    'keep_weeks' => 8,
];
