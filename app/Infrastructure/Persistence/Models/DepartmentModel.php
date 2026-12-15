<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class DepartmentModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_departments';

    protected $guarded = [];
}
