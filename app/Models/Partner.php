<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Support\ShortLink;
use App\Support\TaxId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Parceiro que indica clientes (Superadmin › Planos › Parceiros): o link ods.li/p/CODIGO (ou odsign.com.br/?parceiro=CODIGO, para onde ele vai) leva o código na
 * origem do cadastro (App\Support\SignupOrigin), a conta nasce ligada a ele (accounts.partner_id) com o cupom dele e a
 * comissão é o percentual sobre os pagamentos confirmados dessas contas (App\Services\Marketing\PartnerCommissions).
 */
class Partner extends Model
{
    use HasNumericKey, LogsActivity;

    public const STATUSES = ['active' => 'Ativo', 'inactive' => 'Inativo'];

    protected $fillable = ['name', 'document', 'email', 'phone', 'code', 'coupon_id', 'commission_pct', 'status', 'notes'];

    protected $casts = ['commission_pct' => 'decimal:2'];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** O parceiro ativo do código (a regra dos códigos de cupom, em maiúsculas), ou null. */
    public static function byCode(?string $code): ?self
    {
        return $code ? self::where('code', mb_strtoupper(trim($code)))->where('status', 'active')->first() : null;
    }

    /** No log de atividades, o documento vai com parte oculta. */
    public function activityChanges(array $changes): array
    {
        return isset($changes['document']) ? array_replace($changes, ['document' => TaxId::mask($changes['document'])]) : $changes;
    }

    /** O link do parceiro, para ele divulgar: o curto (ods.li/p/CODIGO) ou, sem ele, o endereço no site. */
    public function link(): string
    {
        return ShortLink::partner($this->code, self::address($this->code));
    }

    /** Para onde o link leva: a página inicial do site com o código. @param  array<string, mixed>  $query  o que mais veio no link (campanha) */
    public static function address(string $code, array $query = []): string
    {
        return 'https://'.config('site.domain').'/?'.http_build_query(['parceiro' => $code] + $query);
    }
}
