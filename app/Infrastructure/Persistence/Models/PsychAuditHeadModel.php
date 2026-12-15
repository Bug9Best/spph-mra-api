<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class PsychAuditHeadModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_psych_head';

    protected $primaryKey = 'session_id';

    protected $guarded = [];
}
