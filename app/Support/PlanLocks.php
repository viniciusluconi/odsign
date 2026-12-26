<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\PlanCatalog;
use App\Services\FeatureManager;
use Illuminate\Support\Collection;

/**
 * Recursos que a pessoa não tem por causa do plano da conta, com o plano à venda mais barato que os tem: o app mostra o
 * recurso com cadeado ("No plano Business", levando o administrador a Plano e cobrança) em vez de escondê-lo. O que o
 * administrador ou o Superadmin desligou (ajuste de usuário ou de conta) segue escondido: não é questão de plano. Só no
 * app web: a API e o app do iPhone não falam de planos (MobileApp::neutral e, no iPhone, PlainText.withoutPlan).
 */
class PlanLocks
{
    /** Recursos com cadeado no app (menu, Preparar e envio de arquivos). */
    public const KEYS = ['templates', 'reports', 'folders', 'bulk_actions', 'access_code', 'auth_document', 'auth_selfie', 'signer_attachments', 'docx_conversion', 'bulk_send', 'reminders', 'webhooks'];

    /** Nome curto de cada recurso nas frases ("Modelos fazem parte do plano Business."). */
    public const NAMES = [
        'templates' => 'Modelos fazem',
        'reports' => 'Relatórios fazem',
        'folders' => 'Pastas fazem',
        'bulk_actions' => 'Ações em lote fazem',
        'access_code' => 'O código de acesso faz',
        'auth_document' => 'A autenticação por documento pessoal faz',
        'auth_selfie' => 'A autenticação por selfie com documento faz',
        'signer_attachments' => 'Os documentos pedidos a quem assina fazem',
        'docx_conversion' => 'Arquivos do Word fazem',
        'bulk_send' => 'Os envios em massa fazem',
        'reminders' => 'Os lembretes automáticos fazem',
        'webhooks' => 'Os webhooks fazem',
    ];

    /** @return array<string, string> chave => nome do plano mais barato à venda que tem o recurso */
    public static function for(?User $user): array
    {
        if (! $user || ! $user->account || $user->is_superadmin) {
            return [];
        }
        $fm = app(FeatureManager::class);
        $plans = null;
        $locked = [];
        foreach (self::KEYS as $key) {
            $why = $fm->explain($key, $user);
            if ($why['enabled'] || ! in_array($why['level'], ['plan', 'global', 'requires'], true)) {
                continue;
            }
            $plans ??= self::plans($user->account);
            $plan = $plans->first(fn (Plan $p) => $fm->forPlan($p->id)[$key] ?? false);
            if ($plan) {
                $locked[$key] = $plan->name;
            }
        }

        return $locked;
    }

    /**
     * O mesmo para o que o plano conta (max_custom_links): o plano à venda mais barato que inclui algum, para quem não tem nenhum no seu. Null com
     * um limite próprio da conta, que valeria também no plano novo.
     */
    public static function withLimit(Account $account, string $limit): ?string
    {
        return $account->plan?->{$limit} === 0 && ($account->custom_limits[$limit] ?? '') === ''
            ? self::plans($account)->first(fn (Plan $p) => $p->{$limit} !== 0)?->name
            : null;
    }

    /** Os planos que a conta pode contratar (pagos, à venda e contratáveis), na versão mensal, do mais barato ao mais caro. @return Collection<int, Plan> */
    protected static function plans(Account $account): Collection
    {
        return PlanCatalog::publicPlans()
            ->filter(fn (Plan $p) => ! $p->monthly_plan_id && $p->id !== $account->plan_id && $p->selfServiceAvailable())
            ->sortBy(fn (Plan $p) => (float) $p->price)
            ->values();
    }

    /**
     * Frase para quem esbarra no recurso fora do plano ("Arquivos do Word fazem parte do plano Business. Fale com o
     * administrador da conta."). Null quando não é questão de plano.
     */
    public static function sentence(?User $user, string $key): ?string
    {
        $plan = self::for($user)[$key] ?? null;
        if (! $plan) {
            return null;
        }
        $who = $user?->isAdmin() ? 'Veja em Configurações › Plano e cobrança.' : 'Fale com o administrador da conta.';

        return (self::NAMES[$key] ?? 'Este recurso faz')." parte do plano {$plan}. {$who}";
    }
}
