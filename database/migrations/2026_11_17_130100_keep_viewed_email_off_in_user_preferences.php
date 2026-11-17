<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O e-mail de abertura do documento ("Aviso de abertura") tinha dois controles: o da conta (Configurações da conta,
 * accounts.settings.notify.viewed) e a preferência de cada remetente. Desde 17/11/2026 vale só a preferência
 * (Configurações › Preferências de notificação). Para ninguém voltar a receber o que a conta tinha desligado, quem é de
 * uma conta com o aviso desligado e ainda não escolheu nada fica com o e-mail desligado na própria preferência. Só
 * acrescenta preferências; a opção antiga da conta continua guardada e deixa de ser lida.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('accounts')->select(['id', 'settings'])->whereNotNull('settings')->orderBy('id')->chunk(200, function ($accounts) {
            foreach ($accounts as $account) {
                $settings = is_string($account->settings) ? json_decode($account->settings, true) : null;
                if (! is_array($settings) || ($settings['notify']['viewed'] ?? true) !== false) {
                    continue;
                }
                foreach (DB::table('users')->where('account_id', $account->id)->get(['id', 'notification_preferences']) as $user) {
                    $prefs = is_string($user->notification_preferences) ? (json_decode($user->notification_preferences, true) ?: []) : [];
                    if (array_key_exists('envelope:viewed', (array) ($prefs['email'] ?? []))) {
                        continue;
                    }
                    $prefs['email'] = (array) ($prefs['email'] ?? []) + ['envelope:viewed' => false];
                    DB::table('users')->where('id', $user->id)->update(['notification_preferences' => json_encode($prefs)]);
                }
            }
        });
    }

    public function down(): void
    {
        // As preferências gravadas são escolhas válidas da pessoa (e o e-mail continua podendo ser ligado na tela).
    }
};
