<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorModel extends Model
{
    public $timestamps = false;

    protected $table = 'master_doctors';

    protected $guarded = [];
}
