<?php

/**
 * Conta nova para as telas de Configurações, Plano e cobrança, Contatos, Notificações e envio em massa (pagamento.spec.ts,
 * configuracoes.spec.ts), no banco de tests/Browser/.app (env.mjs):
 *
 *   php tests/Browser/conta.php '<json>'   devolve em JSON o e-mail do administrador e os ids do envio em massa e dos planos
 *
 * O JSON, com tudo opcional: {"user": {...}, "account": {...}, "plan": "Business", "subscription": {...}, "payments": [{...}],
 * "contacts": ["Nome", ...], "users": 30, "notifications": 600, "envelopes": 1200, "templates": 30, "batch": {"name": "...", "rows": 60, "error": "...", "whatsapp": 12},
 * "rewards": 1, "usage": {"on": true, "overage": true, "card": true, "sent": 14, "invoices": [{...}]}, "links": [{"url": "...", "ending": "loja",
 * "blocked": "team"}], "link_limits": {"max_short_links_month": 3}, "link_limits_after": {"max_custom_links": 0}}. Com "usage", o Pague pelo uso e o
 * excedente estão liberados para a conta; com "links", mesmo vazio, os links curtos. "link_limits_after" vale depois de os links existirem.
 */

use App\Models\Account;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\SavedCard;
use App\Models\Subscription;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsagePlan;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Support\Dates;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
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

$o = json_decode($argv[1] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
$day = fn (int $days) => Carbon::parse(Dates::today())->addDays($days)->toDateString();
$plan = Plan::where('name', $o['plan'] ?? 'Business')->firstOrFail();
$account = Account::create(($o['account'] ?? []) + ['name' => 'Empresa de Teste', 'document' => '529.982.247-25', 'plan_id' => $plan->id, 'status' => 'active']);
$person = fn (array $attributes) => tap((new User)->forceFill($attributes + [
    'account_id' => $account->id, 'name' => 'Rita Remetente', 'email' => 'conta-'.Str::lower(Str::random(12)).'@example.com', 'password' => 'senha-de-teste',
    'role' => 'admin', 'status' => 'active', 'timezone' => 'America/Sao_Paulo', 'email_verified_at' => now(), 'last_login_at' => now(),
]))->save();
$admin = $person($o['user'] ?? []);
$out = ['email' => $admin->email];

if (isset($o['subscription'])) {
    $sub = Subscription::create($o['subscription'] + ['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => 'active', 'value' => 119, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'BOLETO', 'next_due_date' => $day(20)]);
}
foreach ($o['payments'] ?? [] as $i => $p) {
    // "days": o vencimento, contado de hoje.
    Payment::create(['due_date' => $day($p['days'])] + array_diff_key($p, ['days' => 1]) + ['account_id' => $account->id, 'subscription_id' => $sub->id ?? null, 'value' => 119, 'status' => 'received',
        'asaas_payment_id' => 'pay_e2e_'.$account->id.'_'.$i, 'description' => "Mensalidade {$i}", 'invoice_url' => 'https://example.com/cobranca']);
}
foreach ($o['contacts'] ?? [] as $i => $name) {
    Contact::withoutGlobalScopes()->create(['account_id' => $account->id, 'user_id' => $admin->id, 'name' => $name, 'email' => "contato{$i}@example.com", 'phone' => '5511987654321', 'company' => 'Empresa '.$i]);
}
for ($i = 1; $i <= ($o['users'] ?? 0); $i++) {
    $person(['name' => sprintf('Pessoa %02d', $i), 'role' => 'sender']);
}
/** Muitas linhas de uma vez, direto na tabela. */
$many = fn (string $table, int $total, Closure $row) => collect($total ? range(1, $total) : [])->map($row)->chunk(200)->each(fn ($rows) => DB::table($table)->insert($rows->values()->all()));
$many('user_notifications', $o['notifications'] ?? 0, fn (int $i) => ['user_id' => $admin->id, 'type' => 'envelope.completed', 'category' => 'envelopes', 'data' => json_encode(['envelope' => "Contrato {$i}"]), 'created_at' => now()->subMinutes($i), 'updated_at' => now()]);
$many('envelopes', $o['envelopes'] ?? 0, fn (int $i) => ['id' => (string) Str::uuid(), 'account_id' => $account->id, 'sender_id' => $admin->id, 'subject' => "Contrato {$i}", 'status' => 'sent', 'is_template' => false, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
$template = function (string $name) use ($account, $admin) {
    $t = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $account->id, 'sender_id' => $admin->id, 'is_template' => true, 'template_name' => $name, 'subject' => $name, 'status' => 'created']);
    Document::forceCreate(['envelope_id' => $t->id, 'name' => 'contrato.pdf', 'original_path' => 'teste/contrato.pdf', 'pdf_path' => 'teste/contrato.pdf']);

    return $t;
};
for ($i = 1; $i <= ($o['templates'] ?? 0); $i++) {
    $template(sprintf('Contrato de prestação %02d', $i));
}
if ($b = $o['batch'] ?? null) {
    $batch = EnvelopeBatch::withoutGlobalScopes()->forceCreate(['account_id' => $account->id, 'user_id' => $admin->id, 'template_id' => $template($b['name'])->id, 'name' => $b['name'], 'status' => 'done',
        'total' => $b['rows'] ?? 1, 'sent' => 0, 'failed' => $b['rows'] ?? 1]);
    foreach (range(1, $b['rows'] ?? 1) as $line) {
        $batch->rows()->forceCreate(['envelope_batch_id' => $batch->id, 'line' => $line + 1, 'status' => 'failed', 'error' => $b['error'] ?? 'O e-mail não é válido.',
            'data' => ['people' => [['role' => 'Cliente', 'name' => "Pessoa {$line}", 'email' => "pessoa{$line}@example.com", 'channel' => 'email']]]]);
    }
    // Convites do lote que ainda esperam na fila do WhatsApp por QR Code.
    if ($waiting = $b['whatsapp'] ?? 0) {
        $env = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $account->id, 'sender_id' => $admin->id, 'subject' => $b['name'], 'status' => 'sent', 'sent_at' => now(), 'batch_id' => $batch->id]);
        foreach (range(1, $waiting) as $i) {
            WhatsappMessage::create(['account_id' => $account->id, 'envelope_id' => $env->id, 'action' => 'signing_invite', 'provider' => 'qr', 'bulk' => true, 'to' => '5511900000000', 'status' => 'queued']);
        }
    }
    $out['lote'] = $batch->id;
}
if ($o['rewards'] ?? 0) {
    FeatureOverride::create(['scope' => 'account', 'scope_id' => $account->id, 'feature_key' => 'referral', 'enabled' => true]);
    app(FeatureManager::class)->flush();
}
for ($i = 1; $i <= ($o['rewards'] ?? 0); $i++) {
    $referred = Account::create(['name' => "Indicada {$i}", 'status' => 'active']);
    $referral = Referral::create(['referrer_account_id' => $account->id, 'referred_account_id' => $referred->id, 'code' => 'teste', 'status' => 'qualified', 'qualified_at' => now()]);
    ReferralReward::create(['referral_id' => $referral->id, 'account_id' => $account->id, 'role' => 'referrer', 'status' => 'pending']);
}
if (isset($o['usage'])) {
    $u = $o['usage'];
    foreach ([UsageBilling::USAGE, UsageBilling::OVERAGE] as $key) {
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $account->id, 'feature_key' => $key, 'enabled' => true]);
    }
    app(FeatureManager::class)->flush();
    if ($u['card'] ?? false) {
        SavedCard::create(['account_id' => $account->id, 'asaas_customer_id' => 'cus_e2e', 'token' => 'tok_e2e', 'brand' => 'VISA', 'last4' => '1111']);
    }
    $settings = ($u['on'] ?? false ? [UsageBilling::MARK => ['since' => now()->toIso8601String(), 'free_used' => []]] : []) + ($u['overage'] ?? false ? [UsageBilling::OVERAGE_MARK => ['on' => true, 'by' => $admin->id]] : []);
    $account->update(($u['on'] ?? false ? ['plan_id' => UsagePlan::plan()->id] : []) + ['settings' => $settings + ($account->settings ?? [])]);
    $month = UsageBilling::monthOf(now());
    for ($i = 0; $i < ($u['sent'] ?? 0); $i++) {
        UsageRecord::create(['account_id' => $account->id, 'envelope_id' => (string) Str::uuid(), 'kind' => $u['on'] ?? false ? 'usage' : 'overage', 'month' => $month, 'sent_at' => now()]);
    }
    foreach ($u['invoices'] ?? [] as $i => $invoice) {
        UsageInvoice::create($invoice + ['account_id' => $account->id, 'kind' => 'usage', 'month' => Carbon::parse($month)->subMonths(count($u['invoices']) - $i)->toDateString(), 'free' => 5, 'carried' => 0, 'closed_at' => now()]
            + UsagePrice::forMonth($month)->usage($invoice['envelopes'], 5) + ['total' => UsagePrice::forMonth($month)->usage($invoice['envelopes'], 5)['amount']]);
    }
}
if (isset($o['links'])) {
    // Links curtos: a funcionalidade ligada para a conta, com o limite do plano que o teste pede, e os links pelo serviço de verdade.
    FeatureOverride::create(['scope' => 'account', 'scope_id' => $account->id, 'feature_key' => ShortUrls::FEATURE, 'enabled' => true]);
    app(FeatureManager::class)->flush();
    $account->update(['custom_limits' => $o['link_limits'] ?? null]);
    foreach ($o['links'] as $link) {
        $made = app(ShortUrls::class)->create($admin->fresh(), $link['url'], $link['ending'] ?? null);
        isset($link['blocked']) && app(ShortUrls::class)->block($made, $link['blocked']);
    }
    isset($o['link_limits_after']) && $account->update(['custom_limits' => $o['link_limits_after']]);
}
$out['planos'] = Plan::where('active', true)->where('is_public', true)->pluck('id', 'name');
echo json_encode($out);
