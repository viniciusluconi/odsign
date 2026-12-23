<?php

/**
 * Pessoas e envelopes das telas de quem envia (telas.ts), no banco de tests/Browser/.app (env.mjs):
 *
 *   php tests/Browser/telas.php pessoa '<json>'     usuário novo, com a conta dele; devolve o id e o e-mail (e o código das
 *                                                  duas etapas do Superadmin) em JSON
 *   php tests/Browser/telas.php envelope '<json>'   rascunho dele ou, com "send": true, envelope enviado; devolve o id em JSON
 *
 * O JSON da pessoa: {"name": "...", "account": "nome da conta", "folders": 60, "features": ["referral"]}; com "account":
 * null, um Superadmin sem conta. O do envelope: {"email": "de quem envia", "subject": "...", "people": [...], "attrs": {...}, "send": true}.
 */

use App\Models\Account;
use App\Models\FeatureOverride;
use App\Models\Folder;
use App\Models\Plan;
use App\Models\User;
use App\Services\Auth\Totp;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Support\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Nunca o banco de verdade, como em app.php.
if ($app->configurationIsCached() || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== __DIR__.'/.app/banco.sqlite') {
    fwrite(STDERR, "Recusado: este comando só usa o banco de tests/Browser/.app (npm run e2e).\n");
    exit(1);
}
$o = json_decode($argv[2] ?? '{}', true, 512, JSON_THROW_ON_ERROR);

switch ($argv[1] ?? '') {
    case 'pessoa':
        $hasAccount = ! array_key_exists('account', $o) || $o['account'] !== null;
        $account = $hasAccount ? Account::create(['name' => $o['account'] ?? 'Empresa de Teste', 'plan_id' => Plan::where('name', 'Business')->value('id'), 'status' => 'active']) : null;
        $secret = $hasAccount ? null : Totp::secret();
        $user = (new User)->forceFill([
            'account_id' => $account?->id, 'name' => $o['name'] ?? 'Rita Remetente', 'email' => 'pessoa-'.Str::lower(Str::random(12)).'@example.com',
            'password' => 'senha-de-teste', 'role' => $o['role'] ?? 'admin', 'status' => 'active', 'timezone' => 'America/Sao_Paulo', 'email_verified_at' => now(),
            // O Superadmin entra sempre com as duas etapas.
            'is_superadmin' => ! $hasAccount, 'two_factor_method' => $secret ? 'totp' : null, 'two_factor_secret' => $secret, 'two_factor_confirmed_at' => $secret ? now() : null,
        ]);
        $user->save();
        for ($i = 1; $i <= ($o['folders'] ?? 0); $i++) {
            Folder::forceCreate(['account_id' => $account->id, 'user_id' => $user->id, 'name' => 'Pasta '.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
        }
        foreach ($o['features'] ?? [] as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => true]);
        }
        app(FeatureManager::class)->flush();
        echo json_encode(['id' => $user->id, 'email' => $user->email, 'code' => $secret ? Totp::code($secret) : null]);
        break;

    case 'envelope':
        $sender = User::where('email', $o['email'])->firstOrFail();
        auth()->setUser($sender);
        Tenant::set($sender->account_id);
        $service = app(EnvelopeService::class);
        $envelope = $service->createDraft($sender);
        $service->addDocument($envelope, new UploadedFile(base_path('tests/Fixtures/contrato-teste.pdf'), 'contrato.pdf', 'application/pdf', null, true));
        $envelope->update(['subject' => $o['subject'] ?? 'Contrato de teste'] + ($o['attrs'] ?? []));
        $service->syncRecipients($envelope, array_map(fn (array $p, int $i) => $p + [
            'type' => 'signer', 'name' => 'Pessoa '.($i + 1), 'email' => 'pessoa'.($i + 1).'@example.com', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false, 'save_contact' => false,
        ], $o['people'] ?? [[]], array_keys($o['people'] ?? [[]])), false);
        if ($o['send'] ?? false) {
            $service->send($envelope->fresh());
        }
        echo json_encode(['id' => $envelope->id]);
        break;

    default:
        fwrite(STDERR, "Uso: php tests/Browser/telas.php pessoa '<json>' | envelope '<json>'\n");
        exit(1);
}
