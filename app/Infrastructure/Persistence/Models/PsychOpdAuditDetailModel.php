<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class PsychOpdAuditDetailModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_psych_opd_detail';

    protected $primaryKey = 'id';

    protected $guarded = [];
}
