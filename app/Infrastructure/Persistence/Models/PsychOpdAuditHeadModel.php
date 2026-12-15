<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class PsychOpdAuditHeadModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_psych_opd_head';

    protected $primaryKey = 'session_id';

    protected $guarded = [];
}
