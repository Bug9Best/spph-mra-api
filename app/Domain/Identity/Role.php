<?php

namespace App\Domain\Identity;

/** The legacy `users.role` enum: an admin manages the master data, staff record audits. */
enum Role: string
{
    case Admin = 'admin';
    case Staff = 'staff';

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }
}
