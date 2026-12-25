<?php

/**
 * O app dos testes de navegador, pela linha de comando (só com o banco de tests/Browser/.app, env.mjs):
 *
 *   php tests/Browser/app.php install             banco novo, com a conta de teste
 *   php tests/Browser/app.php envelope '<json>'   envelope enviado pelos serviços de verdade; devolve os links em JSON
 *   php tests/Browser/app.php correct <token> <documento|papel|prazo>   correção enviada, com o documento ou só o prazo trocado
 *
 * O JSON do envelope: {"documents": [...], "people": [...], "fields": [...], "subject": "...", "attrs": {...}}. Cada
 * documento é o nome de um arquivo de tests/Fixtures ou a lista das folhas em pontos ([[595, 842], [842, 595]]). Com
 * "photos": ["front", "back"], a primeira pessoa já tem essas fotos aceitas; com "signed": 48, as 48 primeiras já assinaram.
 */

use App\Models\Account;
use App\Models\Feature;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Services\EnvelopeService;
use App\Services\Pdf\PdfFont;
use App\Services\SigningService;
use App\Services\WhatsApp\TemplateSchema;
use App\Support\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Nunca o banco de verdade: com o cache de configuração, as variáveis de env.mjs seriam ignoradas.
if ($app->configurationIsCached() || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== __DIR__.'/.app/banco.sqlite') {
    fwrite(STDERR, "Recusado: este comando só usa o banco de tests/Browser/.app (npm run e2e).\n");
    exit(1);
}

/** PDF fictício com uma folha de cada tamanho; as pontas do texto mostram se a folha aparece inteira na tela. */
$sheets = function (array $sizes): UploadedFile {
    $pdf = new TCPDF('P', 'pt', 'A4');
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetAutoPageBreak(false);
    $font = PdfFont::register($pdf);
    foreach ($sizes as $i => [$w, $h]) {
        $pdf->AddPage($w > $h ? 'L' : 'P', [$w, $h]);
        $pdf->SetFont($font, 'B', max(6, min(14, $w / 30)));
        $pdf->SetXY(20, 24);
        $pdf->Cell($w - 40, 16, 'Folha '.($i + 1));
        $pdf->SetFont($font, '', max(5, min(10, $w / 45)));
        for ($y = 60; $y < $h - 40; $y += 26) {
            $pdf->SetXY(20, $y);
            $pdf->Cell(($w - 40) / 2, 12, 'Texto fictício da folha '.($i + 1));
            $pdf->Cell(($w - 40) / 2, 12, 'fim da linha', 0, 0, 'R');
        }
        $pdf->Rect(10, 10, $w - 20, $h - 20);
    }
    $path = tempnam(sys_get_temp_dir(), 'e2e').'.pdf';
    $pdf->Output($path, 'F');

    return new UploadedFile($path, 'folhas.pdf', 'application/pdf', null, true);
};

/** Assinatura fictícia, como a página a manda: um traço sobre fundo transparente. */
$drawing = imagecreatetruecolor(500, 160);
imagealphablending($drawing, false);
imagesavealpha($drawing, true);
imagefill($drawing, 0, 0, imagecolorallocatealpha($drawing, 0, 0, 0, 127));
imagesetthickness($drawing, 5);
for ($x = 20; $x < 470; $x += 10) {
    imageline($drawing, $x, (int) (80 + 45 * sin($x / 25)), $x + 10, (int) (80 + 45 * sin(($x + 10) / 25)), imagecolorallocatealpha($drawing, 14, 19, 47, 0));
}
ob_start();
imagepng($drawing);
$scribble = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());

switch ($argv[1] ?? '') {
    case 'install':
        Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
        DB::statement('PRAGMA journal_mode = WAL');
        // Os testes da página de assinatura saem todos desta conta: mais envelopes do que o plano dá num mês.
        $account = Account::create(['name' => 'Empresa de Teste', 'custom_limits' => ['max_envelopes_month' => 5000], 'plan_id' => Plan::where('name', 'Business')->value('id'), 'status' => 'active']);
        (new User)->forceFill([
            'account_id' => $account->id, 'name' => 'Rita Remetente', 'email' => 'rita@example.com', 'password' => 'senha-de-teste',
            'role' => 'admin', 'status' => 'active', 'timezone' => 'America/Sao_Paulo', 'email_verified_at' => now(),
        ])->save();
        Setting::put('installed_at', now()->toIso8601String());
        // Preencher com IA: só para quem o teste liga (`features` da pessoa); a leitura é respondida pelo próprio teste.
        Feature::where('key', 'envelopes.ai_recipients')->update(['default_enabled' => false]);
        Integration::create(['type' => 'anthropic', 'active' => true, 'credentials' => ['api_key' => 'chave-de-teste']]);
        // Entrar com o celular e confirmá-lo pelo convite do Início, com os dois canais prontos só para esses códigos (nenhum pedido
        // sai da máquina) e, como na produção, sem o Receber código por SMS.
        Feature::where('key', 'login.phone')->update(['default_enabled' => true]);
        Feature::where('key', 'login.sms')->update(['default_enabled' => false]);
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'tokenDeTeste0123456789abcdefABCDEF', 'webhook_token' => 'TokenDeTeste1234567890abcd']]);
        foreach (['login_code', 'phone_verification'] as $action) {
            SmsAction::create(['action' => $action, 'active' => true]);
        }
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => 'teste', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo', 'verify_token' => 'v', 'api_version' => 'v27.0']]);
        Integration::create(['type' => 'google', 'active' => true, 'credentials' => ['client_id' => '000-teste.apps.googleusercontent.com', 'client_secret' => 'segredo']]);
        $template = WhatsappTemplate::create(['name' => 'odsign_codigo', 'meta_id' => '9001', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação.']]]);
        foreach (['login_code', 'phone_verification'] as $action) {
            WhatsappAction::create(['action' => $action, 'whatsapp_template_id' => $template->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($template, ['codigo', 'nome'])]);
        }
        Setting::put('signup.enabled', '1');
        break;

    case 'envelope':
        $o = json_decode($argv[2] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        $sender = User::where('email', 'rita@example.com')->firstOrFail();
        auth()->setUser($sender);
        Tenant::set($sender->account_id);
        $service = app(EnvelopeService::class);
        $envelope = $service->createDraft($sender);
        foreach ($o['documents'] ?? ['contrato-teste.pdf'] as $doc) {
            $service->addDocument($envelope, is_array($doc) ? $sheets($doc) : new UploadedFile(base_path("tests/Fixtures/{$doc}"), $doc, 'application/pdf', null, true));
        }
        $envelope->update(['subject' => $o['subject'] ?? 'Contrato de teste'] + ($o['attrs'] ?? []));
        $people = $o['people'] ?? [[]];
        $service->syncRecipients($envelope, array_map(fn (array $p, int $i) => $p + [
            'type' => 'signer', 'name' => ['Ana Souza', 'Beto Lima', 'Caio Reis'][$i] ?? 'Pessoa '.($i + 1), 'email' => 'pessoa'.($i + 1).'@example.com', 'routing_order' => 1,
            'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false, 'save_contact' => false,
        ], $people, array_keys($people)), false);
        $recipients = Recipient::where('envelope_id', $envelope->id)->orderBy('id')->get();
        if (! empty($o['fields'])) {
            $first = $envelope->documents()->orderBy('order')->value('id');
            $service->syncFields($envelope, array_map(fn (array $f) => $f + ['document_id' => $first, 'recipient_id' => $recipients[0]->id, 'page' => 1], $o['fields']));
        }
        $service->send($envelope->fresh());
        foreach ($o['photos'] ?? [] as $side) {
            $recipients[0]->identityDocuments()->create(['envelope_id' => $envelope->id, 'side' => $side, 'document_type' => 'rg', 'path' => "teste/{$side}.enc", 'sha256' => str_repeat('0', 64), 'width' => 1600, 'height' => 1009, 'bytes' => 1]);
        }
        $signing = app(SigningService::class);
        foreach ($recipients->take($o['signed'] ?? 0) as $r) {
            $r = $signing->resolve($r->fresh()->shareToken());
            $signing->consent($r);
            if ($r->requiresTaxId()) {
                $signing->saveTaxId($r, '529.982.247-25');
            }
            if ($r->hasAuth('signature') || $r->initialsAllPages()) {
                $signing->adopt($r, 'draw', $scribble, $scribble, $r->name, 'AB');
            }
            $signing->finish($r->fresh()->setRelation('envelope', $envelope->fresh()), null, $r->initialsAllPages());
        }
        Tenant::set($sender->account_id);
        echo json_encode(['id' => $envelope->id, 'tokens' => Recipient::where('envelope_id', $envelope->id)->orderBy('id')->get()->map(fn (Recipient $r) => $r->shareToken())->all()]);
        break;

    case 'correct':
        $envelope = Recipient::findByToken($argv[2])->envelope;
        auth()->setUser($envelope->sender);
        Tenant::set($envelope->account_id);
        $service = app(EnvelopeService::class);
        $service->correct($envelope);
        if ($argv[3] === 'documento') {
            $old = $envelope->documents()->get();
            $service->addDocument($envelope->fresh(), new UploadedFile(base_path('tests/Fixtures/contrato-teste.pdf'), 'contrato corrigido.pdf', 'application/pdf', null, true));
            $old->each(fn ($document) => $service->removeDocument($envelope->fresh(), $document));
        } elseif ($argv[3] === 'papel') {
            $envelope->recipients()->orderBy('id')->first()->update(['sign_as' => ['surety']]);
        } else {
            $envelope->update(['expire_after_days' => 60]);
        }
        $service->send($envelope->fresh());
        break;

    default:
        fwrite(STDERR, "Uso: php tests/Browser/app.php install | envelope '<json>' | correct <token> <documento|papel|prazo>\n");
        exit(1);
}
