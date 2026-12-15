<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class OpdAuditDetailModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_opd_detail';

    protected $primaryKey = 'detail_id';

    protected $guarded = [];
}
