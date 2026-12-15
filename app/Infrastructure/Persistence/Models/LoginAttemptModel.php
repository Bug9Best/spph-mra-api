<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class LoginAttemptModel extends Model
{
    public $timestamps = false;

    protected $table = 'login_attempts';

    protected $guarded = [];
}
