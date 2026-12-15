<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class PsychRehabModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_psych_rehab';

    protected $primaryKey = 'rehab_id';

    protected $guarded = [];
}
