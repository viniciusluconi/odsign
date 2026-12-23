<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cartão guardado da conta, para a fatura do uso: o código que o Asaas devolve no lugar do cartão (cifrado; só serve para o cliente
 * da própria conta lá), a bandeira e os 4 últimos dígitos. Número, validade e CVV nunca são gravados. O código não sai em tela, log
 * nem resposta.
 */
class SavedCard extends Model
{
    protected $fillable = ['account_id', 'asaas_customer_id', 'token', 'brand', 'last4'];

    protected $hidden = ['token'];

    protected $casts = ['token' => 'encrypted'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** "Visa final 2220" */
    public function label(): string
    {
        $brand = $this->brand && $this->brand !== 'UNKNOWN' ? mb_convert_case($this->brand, MB_CASE_TITLE) : 'Cartão';

        return $this->last4 ? "{$brand} final {$this->last4}" : $brand;
    }
}
