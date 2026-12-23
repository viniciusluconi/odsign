<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    use BelongsToAccount, HasNumericKey;

    protected $fillable = ['account_id', 'user_id', 'name'];

    public function envelopes(): HasMany
    {
        return $this->hasMany(Envelope::class);
    }
}
