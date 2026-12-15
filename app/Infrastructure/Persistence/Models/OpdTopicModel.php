<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

class OpdTopicModel extends Model
{
    public $timestamps = false;

    protected $table = 'audit_opd_topic_master';

    protected $guarded = [];

    public $incrementing = false;

    protected $primaryKey = 'topic_id';
}
