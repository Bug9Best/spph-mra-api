<?php

namespace App\Domain\Backup;

use RuntimeException;

/** A backup file that cannot be restored, with a message meant for the admin (Thai). */
final class BackupException extends RuntimeException {}
