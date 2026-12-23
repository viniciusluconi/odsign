<?php

namespace App\Models;

use App\Support\Dates;
use App\Support\TaxId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pagamento recebido de uma conta que foi excluída (decisão de 23/12/2026; Política de privacidade, dados de cobrança e fiscais): só o
 * valor, a data e o CPF ou CNPJ do pagador, por YEARS anos do pagamento. Sem o nome, a conta, o plano nem o número no Asaas.
 */
class ErasedPayment extends Model
{
    use MassPrunable;

    public const YEARS = 5;

    public $timestamps = false;

    protected $fillable = ['value', 'paid_on', 'payer_document'];

    protected $casts = ['value' => 'decimal:2', 'paid_on' => 'date'];

    /** Antes de a conta sair (Erasure::account): os pagamentos recebidos dela nos últimos YEARS anos. */
    public static function keep(Account $account): void
    {
        Payment::where('account_id', $account->id)->where('status', 'received')->orderBy('id')->get()
            ->each(function (Payment $p) use ($account) {
                $on = Dates::local($p->paid_at)?->toDateString() ?? $p->due_date->toDateString();
                if ($on >= self::since()) {
                    self::create(['value' => $p->value, 'paid_on' => $on, 'payer_document' => TaxId::normalize($account->document) ?: null]);
                }
            });
    }

    public static function since(): string
    {
        return Carbon::parse(Dates::today())->subYearsNoOverflow(self::YEARS)->toDateString();
    }

    public function prunable(): Builder
    {
        return static::whereDate('paid_on', '<', self::since());
    }
}
