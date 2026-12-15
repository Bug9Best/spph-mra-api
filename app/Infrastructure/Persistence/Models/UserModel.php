<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** The legacy `users` table: no remember token, and `created_at` is filled by the database. */
class UserModel extends Authenticatable
{
    public $timestamps = false;

    protected $table = 'users';

    protected $guarded = [];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
