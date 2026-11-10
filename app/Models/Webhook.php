<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Webhook extends Model
{
    use BelongsToAccount, LogsActivity, SoftDeletes;

    public const EVENTS = [
        'envelope.sent', 'envelope.delivered', 'envelope.completed', 'envelope.declined', 'envelope.voided',
        'recipient.sent', 'recipient.delivered', 'recipient.signed', 'recipient.declined',
    ];

    protected $fillable = ['account_id', 'url', 'events', 'secret', 'active'];

    protected $hidden = ['secret'];

    protected $casts = ['events' => 'array', 'secret' => 'encrypted', 'active' => 'boolean'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest();
    }

    public function activityLabel(): string
    {
        return $this->url;
    }
}
