<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitorCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['monitor_id', 'at', 'ok', 'ms', 'code'];

    protected $casts = ['at' => 'datetime', 'ok' => 'bool'];
}
