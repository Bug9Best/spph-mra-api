<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class WardModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_wards';

    protected $guarded = [];
}
