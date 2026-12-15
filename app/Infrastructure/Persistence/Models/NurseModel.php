<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class NurseModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_nurses';

    protected $guarded = [];
}
