<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class IpdAuditHeadModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_ipd_head';

    protected $primaryKey = 'session_id';

    protected $guarded = [];
}
