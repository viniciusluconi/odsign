<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Resolve funcionalidades com prioridade: usuário > conta > plano > padrão global. As de BASE (em todos os planos) não
 * olham o plano: usuário > conta > padrão global.
 */
class FeatureManager
{
    /**
     * Funcionalidades que fazem parte do próprio produto e que todo plano tem (decisão de 14/11/2026): não são ligadas nem
     * desligadas por plano (Superadmin › Planos as mostra fixas e ignora ajuste de plano gravado), não aparecem como
     * diferença entre os planos no site nem em Plano e cobrança, que as listam em "Incluído em todos os planos". Seguem
     * valendo o padrão global e os ajustes de conta e de usuário (casos especiais). Documento pessoal e selfie saíram da
     * base em 30/11/2026: o plano gratuito assina só com link pessoal, assinatura na tela e código por e-mail.
     */
    public const BASE = ['envelopes.send', 'contacts', 'login.google', 'login.apple', 'login.sms', 'login.phone', 'envelopes.ai_recipients', 'two_factor.whatsapp', 'auth.firebase.web', 'auth.firebase.apps', 'auth.firebase.mfa', 'billing.usage', 'billing.overage'];

    /**
     * Funcionalidades que dependem de outra: só valem com ela ligada (no app, no site e em Plano e cobrança). O envio em
     * massa parte de um modelo.
     */
    public const REQUIRES = ['bulk_send' => 'templates'];

    public const CATALOG = [
        // área app
        ['key' => 'envelopes.send', 'name' => 'Enviar envelopes', 'area' => 'app'],
        ['key' => 'templates', 'name' => 'Modelos', 'area' => 'app'],
        ['key' => 'contacts', 'name' => 'Contatos', 'area' => 'app'],
        ['key' => 'reports', 'name' => 'Relatórios', 'area' => 'app'],
        ['key' => 'webhooks', 'name' => 'Webhooks de saída', 'area' => 'app'],
        ['key' => 'bulk_actions', 'name' => 'Ações em lote', 'area' => 'app'],
        ['key' => 'access_code', 'name' => 'Código de acesso (assinatura avançada)', 'area' => 'app'],
        ['key' => 'auth_document', 'name' => 'Autenticação por documento pessoal', 'area' => 'app'],
        ['key' => 'auth_selfie', 'name' => 'Autenticação por selfie com documento', 'area' => 'app'],
        ['key' => 'reminders', 'name' => 'Lembretes automáticos', 'area' => 'app'],
        ['key' => 'docx_conversion', 'name' => 'Conversão DOCX → PDF', 'area' => 'app'],
        ['key' => 'folders', 'name' => 'Pastas', 'area' => 'app'],
        ['key' => 'signer_attachments', 'name' => 'Documentos pedidos a quem assina', 'area' => 'app'],
        ['key' => 'bulk_send', 'name' => 'Envio em massa por planilha', 'area' => 'app'],
        // Preencher com IA (11/12/2026): de base (grátis em todos os planos, dentro do limite de leituras de AiReadings), ligada
        // pelo dono no mesmo dia com a Política 2.17; só aparece com a integração Anthropic ligada e com a chave.
        ['key' => 'envelopes.ai_recipients', 'name' => 'Preencher com IA', 'area' => 'app'],
        // Programa de indicação (02/12/2026): nasce desligado (recurso novo), ligado no padrão global quando o dono decidir.
        ['key' => 'referral', 'name' => 'Indique e ganhe', 'area' => 'app', 'default_enabled' => false],
        // Assinatura feita toda pelo WhatsApp (11/12/2026): ligada pelo dono no mesmo dia com a Política 2.17; só aparece
        // com as ações signing_whatsapp prontas em Superadmin › WhatsApp (modelo aprovado e o ID do Flow).
        ['key' => 'whatsapp_signing', 'name' => 'Assinatura pelo WhatsApp', 'area' => 'app'],
        // Formas de entrar no login (conferidas depois que a pessoa é identificada; valem também para o Superadmin).
        ['key' => 'login.google', 'name' => 'Entrar com o Google', 'area' => 'app'],
        // Só no app do iPhone (docs/modulos/app-login.md), com a integração Apple ligada.
        ['key' => 'login.apple', 'name' => 'Iniciar sessão com a Apple', 'area' => 'app'],
        ['key' => 'login.sms', 'name' => 'Entrar com código por SMS', 'area' => 'app'],
        // Celular confirmado no lugar do e-mail, com o código pelo WhatsApp ou SMS (24/12/2026, PhoneLogin): nasce desligada.
        ['key' => 'login.phone', 'name' => 'Entrar com o celular', 'area' => 'app', 'default_enabled' => false],
        // Verificação em duas etapas pelo WhatsApp (11/12/2026): de base (segurança não é diferença de plano) e nasce
        // desligada; só é oferecida com a ação two_factor_code pronta em Superadmin › WhatsApp. Vale para o Superadmin.
        ['key' => 'two_factor.whatsapp', 'name' => 'Verificação em duas etapas pelo WhatsApp', 'area' => 'app', 'default_enabled' => false],
        // Entrada pelo Firebase Authentication (16/12/2026, docs/integracoes/firebase-auth.md): de base e desligadas, ligadas
        // por fase e, no começo, por usuário (Superadmin e equipe primeiro). Desligar devolve a entrada de antes.
        ['key' => 'auth.firebase.web', 'name' => 'Entrar pelo Firebase no site', 'area' => 'app', 'default_enabled' => false],
        ['key' => 'auth.firebase.apps', 'name' => 'Entrar pelo Firebase nos apps', 'area' => 'app', 'default_enabled' => false],
        ['key' => 'auth.firebase.mfa', 'name' => 'Verificação em duas etapas pelo Firebase', 'area' => 'app', 'default_enabled' => false],
        // área superadmin
        // Pague pelo uso e excedente (docs/modulos/pague-pelo-uso.md): nascem desligados e são liberados conta a conta. Confira só por
        // UsageBilling::offered, que não aceita a chave que o banco ainda não tem.
        ['key' => 'billing.usage', 'name' => 'Pague pelo uso', 'area' => 'app', 'default_enabled' => false],
        ['key' => 'billing.overage', 'name' => 'Excedente por envelope', 'area' => 'app', 'default_enabled' => false],
        ['key' => 'superadmin.accounts', 'name' => 'Superadmin: Contas', 'area' => 'superadmin'],
        ['key' => 'superadmin.users', 'name' => 'Superadmin: Usuários', 'area' => 'superadmin'],
        ['key' => 'superadmin.plans', 'name' => 'Superadmin: Planos', 'area' => 'superadmin'],
        ['key' => 'superadmin.billing', 'name' => 'Superadmin: Cobranças', 'area' => 'superadmin'],
        ['key' => 'superadmin.integrations', 'name' => 'Superadmin: Integrações', 'area' => 'superadmin'],
        ['key' => 'superadmin.system', 'name' => 'Superadmin: Sistema', 'area' => 'superadmin'],
        // Terminal do root (docs/modulos/cli.md): desligada para todos e ligada por pessoa, em Equipe.
        ['key' => 'superadmin.cli', 'name' => 'Superadmin: CLI', 'area' => 'superadmin', 'default_enabled' => false],
        ['key' => 'superadmin.team', 'name' => 'Superadmin: Equipe', 'area' => 'superadmin'],
    ];

    public function sync(): void
    {
        foreach (self::CATALOG as $f) {
            Feature::firstOrCreate(['key' => $f['key']], $f + ['default_enabled' => true]);
        }
        $this->flush();
    }

    public function enabled(string $key, ?User $user = null): bool
    {
        $user ??= auth()->user();
        if (isset(self::REQUIRES[$key]) && ! $this->enabled(self::REQUIRES[$key], $user)) {
            return false;
        }
        $data = $this->data();
        if (! array_key_exists($key, $data['features'])) {
            return true; // chave desconhecida não bloqueia
        }

        $o = $data['overrides'];
        if ($user) {
            if (isset($o["user:{$user->id}:{$key}"])) {
                return $o["user:{$user->id}:{$key}"];
            }
            if ($user->account_id && isset($o["account:{$user->account_id}:{$key}"])) {
                return $o["account:{$user->account_id}:{$key}"];
            }
            $planId = $user->account?->plan_id;
            if ($planId && isset($o["plan:{$planId}:{$key}"]) && ! self::isBase($key)) {
                return $o["plan:{$planId}:{$key}"];
            }
        }

        return $data['features'][$key];
    }

    /**
     * Funcionalidade de um recurso da conta inteira (ex.: webhooks), sem usuário: conta > plano > padrão global.
     * Serve onde não há quem esteja logado (link público, fila) ou onde o usuário da vez não decide (o recurso é da conta).
     */
    public function enabledForAccount(string $key, ?Account $account): bool
    {
        if (isset(self::REQUIRES[$key]) && ! $this->enabledForAccount(self::REQUIRES[$key], $account)) {
            return false;
        }
        $data = $this->data();
        if (! array_key_exists($key, $data['features'])) {
            return true; // chave desconhecida não bloqueia
        }

        $o = $data['overrides'];
        if ($account) {
            if (isset($o["account:{$account->id}:{$key}"])) {
                return $o["account:{$account->id}:{$key}"];
            }
            if ($account->plan_id && isset($o["plan:{$account->plan_id}:{$key}"]) && ! self::isBase($key)) {
                return $o["plan:{$account->plan_id}:{$key}"];
            }
        }

        return $data['features'][$key];
    }

    /**
     * Por que a funcionalidade vale o que vale: o valor e o nível que decidiu, na mesma ordem de enabled() (com uma
     * pessoa) e de enabledForAccount() (com uma conta). Níveis: `requires` (depende de outra, desligada, informada em
     * `requires`), `user`, `account`, `plan`, `global` e `unknown` (chave fora do catálogo, que não bloqueia). `base`
     * diz se é de base (FeatureManager::BASE: o plano nunca decide).
     *
     * @return array{enabled: bool, level: string, base: bool, requires?: string}
     */
    public function explain(string $key, User|Account|null $subject = null): array
    {
        $user = $subject instanceof User ? $subject : null;
        $account = $subject instanceof Account ? $subject : $user?->account;
        $base = self::isBase($key);
        if (isset(self::REQUIRES[$key]) && ! $this->explain(self::REQUIRES[$key], $subject)['enabled']) {
            return ['enabled' => false, 'level' => 'requires', 'base' => $base, 'requires' => self::REQUIRES[$key]];
        }
        $data = $this->data();
        if (! array_key_exists($key, $data['features'])) {
            return ['enabled' => true, 'level' => 'unknown', 'base' => $base];
        }

        $o = $data['overrides'];
        if ($user && isset($o["user:{$user->id}:{$key}"])) {
            return ['enabled' => $o["user:{$user->id}:{$key}"], 'level' => 'user', 'base' => $base];
        }
        if ($account && isset($o["account:{$account->id}:{$key}"])) {
            return ['enabled' => $o["account:{$account->id}:{$key}"], 'level' => 'account', 'base' => $base];
        }
        if ($account?->plan_id && isset($o["plan:{$account->plan_id}:{$key}"]) && ! $base) {
            return ['enabled' => $o["plan:{$account->plan_id}:{$key}"], 'level' => 'plan', 'base' => $base];
        }

        return ['enabled' => $data['features'][$key], 'level' => 'global', 'base' => $base];
    }

    /** @return array<string,bool> mapa completo para o frontend */
    public function all(?User $user = null): array
    {
        return collect($this->data()['features'])->keys()->mapWithKeys(fn ($k) => [$k => $this->enabled($k, $user)])->all();
    }

    /** Funcionalidade de base: em todos os planos (o plano não liga nem desliga). */
    public static function isBase(string $key): bool
    {
        return in_array($key, self::BASE, true);
    }

    /**
     * Funcionalidades da área app como valem para um plano (override do plano > padrão global; as de base, só o padrão
     * global), sem olhar conta ou usuário: é o que o site e a tela Plano e cobrança mostram como "incluído no plano".
     *
     * @return array<string,bool>
     */
    public function forPlan(int $planId): array
    {
        $data = $this->data();
        $keys = collect(self::CATALOG)->where('area', 'app')->pluck('key');

        $plan = $keys->filter(fn ($k) => array_key_exists($k, $data['features']))
            ->mapWithKeys(fn ($k) => [$k => self::isBase($k) ? $data['features'][$k] : ($data['overrides']["plan:{$planId}:{$k}"] ?? $data['features'][$k])])
            ->all();
        foreach (self::REQUIRES as $key => $required) {
            if (isset($plan[$key]) && ! ($plan[$required] ?? true)) {
                $plan[$key] = false;
            }
        }

        return $plan;
    }

    public function flush(): void
    {
        Cache::memo()->forget('features.data');
    }

    protected function data(): array
    {
        try {
            // memo: uma leitura do cache (que fica no banco) por requisição, e não uma por funcionalidade conferida.
            return Cache::memo()->remember('features.data', 300, fn () => [
                'features' => Feature::pluck('default_enabled', 'key')->map(fn ($v) => (bool) $v)->all(),
                'overrides' => FeatureOverride::all()->mapWithKeys(fn ($o) => ["{$o->scope}:{$o->scope_id}:{$o->feature_key}" => (bool) $o->enabled])->all(),
            ]);
        } catch (\Throwable) {
            return ['features' => [], 'overrides' => []];
        }
    }
}
