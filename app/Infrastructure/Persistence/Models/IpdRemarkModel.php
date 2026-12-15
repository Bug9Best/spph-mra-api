<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class IpdRemarkModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_standard_remarks';

    protected $guarded = [];
}
