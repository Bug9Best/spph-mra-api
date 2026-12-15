<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class HospitalSettingsModel extends Model
{
    public $timestamps = false;

    protected $table = 'hospital_settings';

    protected $guarded = [];
}
