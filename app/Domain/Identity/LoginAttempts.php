<?php

namespace App\Domain\Identity;

/**
 * The legacy `login_attempts` lockout: 5 failures for one username or 20 for one address within 15 minutes
 * lock sign-in until 15 minutes after the last failure.
 */
interface LoginAttempts
{
    /** Seconds the caller must still wait, or 0 when sign-in is allowed. */
    public function lockedForSeconds(string $username, string $ip): int;

    /** A success also clears that username's failure streak. */
    public function record(string $username, string $ip, bool $success): void;
}
