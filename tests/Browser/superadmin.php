<?php

/**
 * As telas do Superadmin nos testes de navegador (superadmin.spec.ts), no banco de tests/Browser/.app (env.mjs):
 *
 *   php tests/Browser/superadmin.php dados              contas e envios fictícios, com nomes compridos; devolve os ids em JSON
 *   php tests/Browser/superadmin.php membro ['<json>']  membro novo da equipe, com os módulos da lista ou com todos; devolve o
 *                                                       e-mail e o código das duas etapas
 */

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\Auth\Totp;
use App\Services\FeatureManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Nunca o banco de verdade, como em app.php.
if ($app->configurationIsCached() || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== __DIR__.'/.app/banco.sqlite') {
    fwrite(STDERR, "Recusado: este comando só usa o banco de tests/Browser/.app (npm run e2e).\n");
    exit(1);
}

$person = function (array $attributes): User {
    $user = (new User)->forceFill($attributes + [
        'password' => 'senha-de-teste', 'role' => 'admin', 'status' => 'active', 'timezone' => 'America/Sao_Paulo', 'email_verified_at' => now(),
    ]);
    $user->save();

    return $user;
};

switch ($argv[1] ?? '') {
    case 'dados':
        $long = Account::where('email', 'associacao@example.com')->first();
        if (! $long) {
            $plan = Plan::create(['name' => 'Plano com desconto', 'price' => 34.52, 'discount_pct' => 16, 'cycle' => 'monthly', 'max_envelopes_month' => 20, 'active' => true]);
            $long = Account::create(['name' => 'Associação Beneficente dos Profissionais da Educação do Município de São José do Rio Preto', 'email' => 'associacao@example.com', 'plan_id' => $plan->id, 'status' => 'active']);
            $maria = $person(['account_id' => $long->id, 'name' => 'Maria Aparecida dos Santos Oliveira', 'email' => 'maria@example.com']);
            // Painel: um job que falhou de vez e uma prova que não saiu.
            DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\DeliverWebhook']), 'exception' => 'RuntimeException: O destino não respondeu', 'failed_at' => now()]);
            $envelope = Envelope::forceCreate(['account_id' => $long->id, 'sender_id' => $maria->id, 'subject' => 'Contrato', 'status' => 'completed', 'completed_at' => now()]);
            EnvelopeProof::forceCreate(['envelope_id' => $envelope->id, 'account_id' => $long->id, 'kind' => 'timestamp', 'status' => 'failed', 'subject_sha256' => str_repeat('a', 64), 'attempts' => 9, 'last_attempt_at' => now(), 'last_error' => 'A autoridade do carimbo não respondeu.']);
        }
        echo json_encode(['conta' => $long->id, 'pessoa' => User::where('email', 'maria@example.com')->value('id')]);
        break;

    case 'membro':
        $secret = Totp::secret();
        $member = $person(['name' => 'Sueli Suporte', 'email' => 'sueli-'.Str::lower(Str::random(10)).'@example.com', 'is_superadmin' => true, 'account_id' => User::where('email', 'rita@example.com')->value('account_id'),
            'two_factor_method' => 'totp', 'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()]);
        if (isset($argv[2])) {
            $modules = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
            foreach (array_keys(TeamController::MODULES) as $key) {
                FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $member->id, 'enabled' => in_array($key, $modules, true)]);
            }
            app(FeatureManager::class)->flush();
        }
        echo json_encode(['email' => $member->email, 'code' => Totp::code($secret)]);
        break;

    default:
        fwrite(STDERR, "Uso: php tests/Browser/superadmin.php dados | membro ['<módulos em json>']\n");
        exit(1);
}
