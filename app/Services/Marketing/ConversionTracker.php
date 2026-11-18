<?php

namespace App\Services\Marketing;

use App\Models\Account;
use App\Models\MarketingEvent;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Facades\Log;

/**
 * Marcos de cada conta no funil (tabela marketing_events), a base do relatório Origem e das conversões enviadas às
 * plataformas de anúncio (docs/modulos/medicao-e-atribuicao.md). Cada evento entra uma vez por conta, evento e
 * referência; gravar nunca interrompe o cadastro, o envio, a assinatura ou o pagamento (safely).
 *
 * Ficam de fora: as contas da operação (com Superadmin), o plano Interno, as cortesias, a conta da revisão da Apple e o
 * que acontece no "acessar como".
 */
class ConversionTracker
{
    /** Eventos do funil e o que cada um quer dizer. */
    public const EVENTS = [
        'cadastro' => 'Conta criada pelo cadastro',
        'ativacao' => '1º envelope enviado a outra pessoa',
        'conclusao_1' => '1º envelope concluído',
        'teste_iniciado' => 'Teste grátis de um plano iniciado',
        'checkout_iniciado' => 'Contratação iniciada (pedido)',
        'pagamento_1' => '1º pagamento confirmado',
        'renovacao' => 'Renovação paga',
        'cancelamento' => 'Plano cancelado, teste ou período grátis encerrado',
        'estorno' => 'Pagamento estornado',
    ];

    /** Roda a gravação sem nunca interromper quem chamou. */
    public static function safely(callable $fn): void
    {
        try {
            $fn(app(self::class));
        } catch (\Throwable $e) {
            Log::warning('Não foi possível registrar o evento do funil.', ['error' => $e->getMessage()]);
        }
    }

    /** Conta que não entra na medição. */
    public static function excluded(Account $account): bool
    {
        if (session()->has('impersonator_id')) {
            return true;
        }
        // Consultas novas, sem carregar relações na conta recebida (quem chamou segue usando a mesma instância).
        if (Plan::withTrashed()->whereKey($account->plan_id)->value('name') === PlanCatalogSeeder::PROTECTED || ! empty($account->settings['app_review'])) {
            return true;
        }
        if ($account->subscription()->first()?->courtesy) {
            return true;
        }

        return User::where('account_id', $account->id)->where('is_superadmin', true)->exists();
    }

    /** Grava o evento (uma vez por conta, evento e referência). Devolve a linha nova, ou null quando já existia ou não vale. */
    public function record(Account $account, string $event, string $reference = 'conta', ?int $valueCents = null, ?\DateTimeInterface $at = null): ?MarketingEvent
    {
        if (! isset(self::EVENTS[$event]) || self::excluded($account)) {
            return null;
        }
        $row = MarketingEvent::firstOrCreate(
            ['account_id' => $account->id, 'event' => $event, 'reference' => mb_substr($reference, 0, 80)],
            ['value_cents' => $valueCents, 'currency' => 'BRL', 'occurred_at' => $at ?? now()],
        );

        return $row->wasRecentlyCreated ? $row : null;
    }

    /** Valor em centavos de um valor em reais. */
    public static function cents(float|string|null $value): ?int
    {
        return $value === null ? null : (int) round((float) $value * 100);
    }
}
