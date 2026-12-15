<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class CoderModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_coders';

    protected $guarded = [];
}
