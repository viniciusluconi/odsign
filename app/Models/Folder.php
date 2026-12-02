<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    use BelongsToAccount;

    protected $fillable = ['account_id', 'user_id', 'name'];

    public function envelopes(): HasMany
    {
        return $this->hasMany(Envelope::class);
    }
}
