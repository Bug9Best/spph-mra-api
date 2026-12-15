<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class OpdAuditHeadModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_opd_head';

    protected $primaryKey = 'session_id';

    protected $guarded = [];
}
