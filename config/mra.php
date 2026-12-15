<?php

return [
    /**
     * Folder that holds uploaded hospital logos under assets/images/. Point it at the legacy app's folder
     * (mra-v3.2.0/mra) while both apps run, so they show the same logo.
     */
    'asset_root' => env('MRA_ASSET_ROOT', storage_path('app/public')),

    /** Written into every backup file's header (legacy wrote its VERSION file, e.g. 3.2.0). */
    'version' => env('MRA_VERSION', '4.0.0'),

    /** Where the automatic safety copies made before a restore are kept (outside the web root). */
    'backup_dir' => env('MRA_BACKUP_DIR', storage_path('app/private/backups')),
];
