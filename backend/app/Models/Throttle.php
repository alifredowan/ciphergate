<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Throttle extends Model
{
    protected $guarded = [];
    protected $attributes = ['attempts' => 0, 'level' => 0];
    protected $casts = ['locked_until' => 'datetime'];
}
