<?php

namespace App\Services\Marketing;

use App\Models\Account;
use App\Models\MarketingConversion;
use App\Models\MarketingEvent;
use App\Models\Plan;
use App\Models\User;
use App\Support\SignupOrigin;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Marcos de cada conta no funil (tabela marketing_events), a base do relatório Origem e das conversões do Google Ads
 * (docs/modulos/medicao-e-atribuicao.md). Cada evento entra uma vez por conta, evento e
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

    /** Motivo da linha que não vai (marketing_conversions.last_response). */
    public const OPPOSED = 'Oposição ao envio registrada na conta.';

    /** Contas em que alguém se opôs à medição de anúncios (Meu perfil › Medição de anúncios), para as consultas. */
    public static function opposed(): Builder
    {
        return User::whereNotNull('ad_tracking_opt_out_at')->whereNotNull('account_id')->select('account_id');
    }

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
        if (Plan::query()->whereKey($account->plan_id)->value('name') === PlanCatalogSeeder::PROTECTED || ! empty($account->settings['app_review'])) {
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
        if (! $row->wasRecentlyCreated) {
            return null;
        }
        try {
            $this->queue($row, $account);
        } catch (\Throwable $e) {
            Log::warning('Não foi possível preparar a conversão para o Google Ads.', ['event' => $event, 'error' => $e->getMessage()]);
        }

        return $row;
    }

    /**
     * Saída para o Google Ads ligado (ConversionDestinations): uma linha quando a conta chegou por um clique do anúncio
     * (gclid guardado) e o marco está dentro de 90 dias dele. Com a oposição de alguém da conta ao envio
     * (users.ad_tracking_opt_out_at), a linha nasce "skipped" e nada sai. Sai no arquivo de importação (ConversionFeeds),
     * que confere a oposição de novo.
     */
    protected function queue(MarketingEvent $event, Account $account): void
    {
        if (! ConversionDestinations::anyEnabled()) {
            return;
        }
        $origin = SignupOrigin::normalize($account->settings['signup']['origin'] ?? null);
        $optedOut = self::opposed()->where('account_id', $account->id)->exists();
        foreach (array_keys(ConversionDestinations::TYPES) as $destination) {
            if (! ConversionDestinations::conversionName($destination, $event->event) || ! ConversionDestinations::eligible($destination, $origin, $event, $account->created_at)) {
                continue;
            }
            MarketingConversion::firstOrCreate(
                ['marketing_event_id' => $event->id, 'destination' => $destination],
                ['status' => $optedOut ? 'skipped' : 'pending', 'last_response' => $optedOut ? self::OPPOSED : null],
            );
        }
    }

    /** Valor em centavos de um valor em reais. */
    public static function cents(float|string|null $value): ?int
    {
        return $value === null ? null : (int) round((float) $value * 100);
    }
}
