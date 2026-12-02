<?php

use App\Jobs\CancelAsaasSubscription;
use App\Services\Storage\DocumentStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Exclusão definitiva (02/12/2026): acaba a lixeira. O que estava nela sai de vez (com os arquivos dos envelopes), as
 * colunas `deleted_at` saem e os envios de envelopes excluídos passam a ser contados em `deleted_envelope_sends`.
 * Plano excluído que ainda tem contas ou assinaturas não pode sair: fica inativo e fora do site. Na central de
 * notificações, arquivar vira excluir: as arquivadas saem, com a coluna.
 */
return new class extends Migration
{
    protected const TABLES = ['envelopes', 'folders', 'contacts', 'webhooks', 'users', 'accounts', 'coupons', 'partners', 'plans'];

    public function up(): void
    {
        Schema::create('deleted_envelope_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at')->index();
        });

        $dirs = [];
        $asaas = [];
        DB::transaction(function () use (&$dirs, &$asaas) {
            $trashed = fn (string $t) => DB::table($t)->whereNotNull('deleted_at');

            // Contas: tudo o que é delas sai junto (envelopes, usuários; o resto pela cascata do banco).
            foreach ($trashed('accounts')->pluck('id') as $accountId) {
                $dirs[] = "envelopes/{$accountId}";
                array_push($asaas, ...DB::table('subscriptions')->where('account_id', $accountId)->where('status', '<>', 'canceled')
                    ->whereNotNull('asaas_subscription_id')->pluck('asaas_subscription_id')->all());
                DB::table('envelopes')->where('account_id', $accountId)->delete();
                DB::table('users')->where('account_id', $accountId)->where('is_superadmin', false)->delete();
                DB::table('users')->where('account_id', $accountId)->update(['account_id' => null]);
                DB::table('accounts')->where('id', $accountId)->delete();
            }

            // Envelopes e modelos: o envio continua contando no limite do mês.
            foreach ($trashed('envelopes')->get(['id', 'account_id', 'is_template', 'sent_at']) as $e) {
                if (! $e->is_template && $e->sent_at) {
                    DB::table('deleted_envelope_sends')->insert(['account_id' => $e->account_id, 'sent_at' => $e->sent_at]);
                }
                $dirs[] = "envelopes/{$e->account_id}/{$e->id}";
                DB::table('envelopes')->where('id', $e->id)->delete();
            }

            // Usuários: envelopes e pastas passam para um administrador ativo da conta (ou outro usuário ativo).
            foreach ($trashed('users')->get(['id', 'account_id']) as $u) {
                $heir = $u->account_id ? DB::table('users')->where('account_id', $u->account_id)->whereNull('deleted_at')->whereKeyNot($u->id)
                    ->orderByRaw("case when role = 'admin' then 0 else 1 end")->orderBy('id')->value('id') : null;
                if ($heir) {
                    DB::table('envelopes')->where('sender_id', $u->id)->update(['sender_id' => $heir]);
                    DB::table('folders')->where('user_id', $u->id)->update(['user_id' => $heir]);
                } else {
                    foreach (DB::table('envelopes')->where('sender_id', $u->id)->get(['id', 'account_id']) as $e) {
                        $dirs[] = "envelopes/{$e->account_id}/{$e->id}";
                    }
                    DB::table('envelopes')->where('sender_id', $u->id)->delete();
                }
                DB::table('users')->where('id', $u->id)->delete();
            }

            foreach (['folders', 'contacts', 'webhooks', 'coupons', 'partners'] as $t) {
                $trashed($t)->delete();
            }

            // Planos: só sai o que ninguém usa; o resto fica inativo e fora do site.
            foreach ($trashed('plans')->pluck('id') as $planId) {
                $used = DB::table('accounts')->where('plan_id', $planId)->exists()
                    || DB::table('subscriptions')->where('plan_id', $planId)->whereIn('status', ['active', 'pending', 'overdue'])->exists();
                $used
                    ? DB::table('plans')->where('id', $planId)->update(['active' => false, 'is_public' => false, 'deleted_at' => null])
                    : DB::table('plans')->where('id', $planId)->delete();
            }
        });

        foreach (self::TABLES as $t) {
            if (Schema::hasColumn($t, 'deleted_at')) {
                Schema::table($t, fn (Blueprint $table) => $table->dropSoftDeletes());
            }
        }
        if (Schema::hasColumn('user_notifications', 'archived_at')) {
            DB::table('user_notifications')->whereNotNull('archived_at')->delete();
            Schema::table('user_notifications', function (Blueprint $table) {
                $table->dropIndex(['user_id', 'archived_at', 'created_at']);
                $table->dropColumn('archived_at');
                $table->index(['user_id', 'created_at']);
            });
        }

        $storage = app(DocumentStorage::class);
        foreach (array_unique($dirs) as $dir) {
            try {
                $storage->disk()->deleteDirectory($dir);
            } catch (Throwable $e) {
                Log::warning('Exclusão definitiva: falha ao apagar a pasta.', ['path' => $dir, 'reason' => $e->getMessage()]);
            }
        }
        foreach (array_unique($asaas) as $id) {
            CancelAsaasSubscription::dispatch($id);
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('user_notifications', 'archived_at')) {
            Schema::table('user_notifications', function (Blueprint $table) {
                $table->dropIndex(['user_id', 'created_at']);
                $table->timestamp('archived_at')->nullable();
                $table->index(['user_id', 'archived_at', 'created_at']);
            });
        }
        foreach (self::TABLES as $t) {
            if (! Schema::hasColumn($t, 'deleted_at')) {
                Schema::table($t, fn (Blueprint $table) => $table->softDeletes());
            }
        }
        Schema::dropIfExists('deleted_envelope_sends');
    }
};
