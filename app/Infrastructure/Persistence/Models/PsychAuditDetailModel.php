<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class PsychAuditDetailModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_psych_detail';

    protected $primaryKey = 'detail_id';

    protected $guarded = [];
}
