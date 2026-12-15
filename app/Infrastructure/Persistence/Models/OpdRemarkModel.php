<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class OpdRemarkModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_standard_remarks_opd';

    protected $guarded = [];
}
