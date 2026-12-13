<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hotspot extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['acquired_at' => 'datetime'];
}