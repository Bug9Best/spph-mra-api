<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class IpdAuditDetailModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_ipd_detail';

    protected $primaryKey = 'detail_id';

    protected $guarded = [];
}
