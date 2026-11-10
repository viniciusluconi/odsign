<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    use BelongsToAccount, LogsActivity, SoftDeletes;

    protected $fillable = ['account_id', 'user_id', 'name', 'email', 'company', 'shared'];

    protected $casts = ['shared' => 'boolean'];
}
