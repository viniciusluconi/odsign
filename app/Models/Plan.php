<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'price', 'cycle', 'max_users', 'max_envelopes_month', 'max_storage_mb', 'max_whatsapp_month', 'active'];

    /** max_whatsapp_month: envios pelo WhatsApp da plataforma por mês (vazio = ilimitado, 0 = não incluído). */
    protected $casts = ['price' => 'decimal:2', 'active' => 'boolean', 'max_users' => 'integer', 'max_envelopes_month' => 'integer', 'max_storage_mb' => 'integer', 'max_whatsapp_month' => 'integer'];

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** Valor mensal equivalente (para MRR). */
    public function monthlyValue(): float
    {
        return $this->cycle === 'yearly' ? round((float) $this->price / 12, 2) : (float) $this->price;
    }
}
