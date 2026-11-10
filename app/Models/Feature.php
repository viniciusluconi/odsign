<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feature extends Model
{
    protected $fillable = ['key', 'name', 'area', 'default_enabled'];

    protected $casts = ['default_enabled' => 'boolean'];
}
