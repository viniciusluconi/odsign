<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo próprio do Atendimento no Superadmin (`superadmin.support`): as conversas do WhatsApp, do app e do site e o
 * assistente de IA, que antes exigiam o módulo Integrações (com as credenciais do Asaas, do S3 e da Meta).
 *
 * As permissões da Equipe são ajustes por usuário (TeamController::sync grava um ligado ou desligado para cada módulo)
 * e o padrão global das chaves `superadmin.*` é ligado. Para ninguém ganhar o Atendimento sem querer, cada membro da
 * equipe recebe o ajuste explícito: ligado para quem já tem Integrações (que já atendia) e para quem está no perfil
 * Suporte (só Contas e Usuários); desligado para os demais.
 */
return new class extends Migration
{
    /** Módulos que existiam antes desta migração (o perfil de cada membro é lido sobre eles). */
    protected const MODULES = ['superadmin.accounts', 'superadmin.users', 'superadmin.plans', 'superadmin.billing', 'superadmin.integrations', 'superadmin.system', 'superadmin.team'];

    /** Perfil Suporte da Equipe: Contas e Usuários. */
    protected const SUPPORT_PROFILE = ['superadmin.accounts', 'superadmin.users'];

    public function up(): void
    {
        if (! Schema::hasTable('features') || ! Schema::hasTable('feature_overrides')) {
            return;
        }
        DB::table('features')->insertOrIgnore(['key' => 'superadmin.support', 'name' => 'Superadmin: Atendimento', 'area' => 'superadmin', 'default_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);

        $defaults = DB::table('features')->whereIn('key', self::MODULES)->pluck('default_enabled', 'key')->map(fn ($v) => (bool) $v);
        $overrides = DB::table('feature_overrides')->whereIn('feature_key', self::MODULES)->get()
            ->mapWithKeys(fn ($o) => ["{$o->scope}:{$o->scope_id}:{$o->feature_key}" => (bool) $o->enabled]);
        $plans = DB::table('accounts')->pluck('plan_id', 'id');

        foreach (DB::table('users')->where('is_superadmin', true)->get(['id', 'account_id']) as $user) {
            // Mesma ordem do FeatureManager::enabled: usuário > conta > plano > padrão global (chave sem linha: ligada).
            $enabled = collect(self::MODULES)->filter(function (string $key) use ($user, $overrides, $defaults, $plans) {
                $plan = $user->account_id ? ($plans[$user->account_id] ?? null) : null;

                return $overrides["user:{$user->id}:{$key}"]
                    ?? ($user->account_id ? ($overrides["account:{$user->account_id}:{$key}"] ?? null) : null)
                    ?? ($plan ? ($overrides["plan:{$plan}:{$key}"] ?? null) : null)
                    ?? ($defaults[$key] ?? true);
            })->values()->all();
            $grant = in_array('superadmin.integrations', $enabled, true) || (count($enabled) === count(self::SUPPORT_PROFILE) && ! array_diff(self::SUPPORT_PROFILE, $enabled));

            DB::table('feature_overrides')->updateOrInsert(
                ['feature_key' => 'superadmin.support', 'scope' => 'user', 'scope_id' => $user->id],
                ['enabled' => $grant, 'created_at' => now(), 'updated_at' => now()],
            );
        }
        $this->flush();
    }

    public function down(): void
    {
        if (! Schema::hasTable('features') || ! Schema::hasTable('feature_overrides')) {
            return;
        }
        DB::table('feature_overrides')->where('feature_key', 'superadmin.support')->delete();
        DB::table('features')->where('key', 'superadmin.support')->delete();
        $this->flush();
    }

    /** O FeatureManager guarda as funcionalidades em cache por 5 min. */
    protected function flush(): void
    {
        try {
            Cache::forget('features.data');
        } catch (Throwable) {
            // sem cache disponível na migração: expira sozinho
        }
    }
};
