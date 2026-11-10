<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class FeatureOverride extends Model
{
    use LogsActivity;

    protected $fillable = ['feature_key', 'scope', 'scope_id', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    public function activityLabel(): string
    {
        return "{$this->feature_key} ({$this->scope}#{$this->scope_id})";
    }
}
