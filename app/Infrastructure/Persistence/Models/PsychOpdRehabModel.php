<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class PsychOpdRehabModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_psych_opd_rehab';

    protected $primaryKey = 'id';

    protected $guarded = [];
}
