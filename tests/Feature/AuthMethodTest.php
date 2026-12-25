<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\EmailCode;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\IdentityDocument;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Identity\IdDocumentClassifier;
use App\Services\Identity\IdDocumentService;
use App\Services\Identity\ImageAnalyzer;
use App\Services\IntegrationConfigurator;
use App\Services\Pdf\PdfService;
use App\Services\Sms\FirebasePhoneAuth;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Support\Dates;
use App\Support\LegalInfo;
use App\Support\Trail;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Forma de autenticação (assinatura na tela, token por SMS/WhatsApp, documento pessoal), envio direto pela tela
 * Preparar (sem a etapa de campos) e a folha de assinaturas anexada ao documento final. O OCR (Tesseract) e o SMS
 * (SMS Mais) são simulados.
 */
class AuthMethodTest extends TestCase
{
    /** 1x1 PNG transparente */
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected const CNH_FRONT = "REPÚBLICA FEDERATIVA DO BRASIL\nMINISTÉRIO DA INFRAESTRUTURA\nDEPARTAMENTO NACIONAL DE TRÂNSITO\nCARTEIRA NACIONAL DE HABILITAÇÃO\nNOME\nMARIA DA SILVA\nDOC. IDENTIDADE / ÓRG. EMISSOR / UF\nCPF 123.456.789-09\nDATA NASCIMENTO 04/05/1985\nFILIAÇÃO\nCAT. HAB. AB\nVALIDADE 10/10/2030\n1ª HABILITAÇÃO 12/03/2005";

    protected const CNH_BACK = "OBSERVAÇÕES\nEAR\nLOCAL\nSÃO PAULO, SP\nDATA EMISSÃO\n10/10/2025\nASSINATURA DO EMISSOR\nDETRAN SP\nVÁLIDA EM TODO O TERRITÓRIO NACIONAL";

    protected const CONTRACT = "CONTRATO DE PRESTAÇÃO DE SERVIÇOS\nNOME: Maria da Silva, nacionalidade brasileira, CPF 123.456.789-09, data de nascimento 04/05/1985.\nO contrato tem validade de 12 meses a contar de 10/10/2025.";

    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env;
    }

    /** Salva e envia pela tela Preparar ("Enviar para assinatura"). */
    protected function sendFromPrepare(Envelope $env, array $recipients)
    {
        return $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => $recipients, 'send' => true]);
    }

    protected function signer(array $extra = []): array
    {
        return array_replace(['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'signature'], $extra);
    }

    /** Tesseract "instalado" e, a cada leitura, o próximo texto da lista. */
    protected function fakeOcr(array $texts = []): void
    {
        $reads = Process::sequence();
        foreach ($texts as $t) {
            $reads->push(Process::result($t));
        }
        Process::fake([
            '*--list-langs*' => Process::result("List of available languages in \"/usr/share/tesseract-ocr/5/tessdata/\" (3):\neng\nosd\npor\n"),
            '*stdout*' => $reads->dontFailWhenEmpty(),
        ]);
    }

    /**
     * Foto de documento como o navegador envia: recorte da moldura (cartão claro com texto e foto sobre a mesa escura,
     * com 4,5% de folga). $layout muda o conteúdo (frente com foto, verso só com linhas e um QR).
     */
    protected function cardPhoto(string $layout = 'front', int $seed = 1): UploadedFile
    {
        mt_srand($seed);
        $w = 1200;
        $h = 760;
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 40, 38, 36));
        imagefilledrectangle($im, 54, 34, $w - 54, $h - 34, imagecolorallocate($im, 214, 232, 214));
        $ink = imagecolorallocate($im, 25, 30, 40);
        if ($layout === 'front') {
            imagefilledrectangle($im, 100, 140, 360, 560, imagecolorallocate($im, 110, 110, 115));
        } else {
            imagefilledrectangle($im, 900, 120, 1090, 310, $ink);
        }
        $x0 = $layout === 'front' ? 400 : 100;
        for ($y = 110; $y < $h - 90; $y += 42) {
            for ($x = $x0; $x < ($layout === 'front' ? $w - 100 : 860); $x += mt_rand(22, 40)) {
                imagefilledrectangle($im, $x, $y, $x + mt_rand(8, 18), $y + mt_rand(14, 22), $ink);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'card').'.jpg';
        imagejpeg($im, $path, 90);

        return new UploadedFile($path, "{$layout}.jpg", 'image/jpeg', null, true);
    }

    /** @var array<int, string> fotos de documentPhoto já geradas, por nível de desfoque */
    protected static array $documentPhotos = [];

    /**
     * Documento mais parecido com um real (fundo de segurança com linhas onduladas finas, quadros, foto e texto fino),
     * como o navegador envia (moldura + folga, em JPEG). $blur: foto fora de foco, em passadas do desfoque gaussiano do
     * GD sobre a foto reduzida a 1/4 (σ ≈ 4·√(n/2) px; na foto inteira seria lento demais): 4 fica entre o limite
     * normal e o afrouxado; 8 passa dos dois.
     */
    protected function documentPhoto(int $blur = 0): UploadedFile
    {
        if (! isset(self::$documentPhotos[$blur])) {
            [$w, $h] = [1200, 760];
            $im = imagecreatetruecolor($w, $h);
            imagefill($im, 0, 0, imagecolorallocate($im, 40, 38, 36));
            imagefilledrectangle($im, 54, 34, $w - 54, $h - 34, imagecolorallocate($im, 206, 228, 210));
            $guilloche = imagecolorallocate($im, 150, 190, 165);
            for ($k = 0; $k < 40; $k++) {
                $prev = null;
                for ($x = 60; $x < $w - 60; $x += 4) {
                    $y = (int) (60 + $k * 16 + 7 * sin($x / 23 + $k));
                    if ($prev) {
                        imageline($im, $prev[0], $prev[1], $x, $y, $guilloche);
                    }
                    $prev = [$x, $y];
                }
            }
            for ($y = 150; $y < 560; $y++) {
                $v = (int) (90 + 80 * ($y - 150) / 410);
                imageline($im, 100, $y, 360, $y, imagecolorallocate($im, $v, $v, $v + 5));
            }
            imagefilledellipse($im, 230, 330, 150, 190, imagecolorallocate($im, 190, 150, 125));
            $ink = imagecolorallocate($im, 25, 30, 40);
            $box = imagecolorallocate($im, 60, 110, 80);
            for ($r = 0; $r < 9; $r++) {
                $y = 110 + $r * 62;
                imagerectangle($im, 400, $y, $w - 100, $y + 48, $box);
                imagestring($im, 2, 406, $y + 4, 'NOME / FILIACAO / DATA DE NASCIMENTO', $box);
                imagestring($im, 5, 406, $y + 22, 'MARIA DA SILVA SANTOS 123.456.789-09', $ink);
            }
            if ($blur) {
                $small = imagecreatetruecolor(intdiv($w, 4), intdiv($h, 4));
                imagecopyresampled($small, $im, 0, 0, 0, 0, intdiv($w, 4), intdiv($h, 4), $w, $h);
                for ($i = 0; $i < $blur; $i++) {
                    imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
                }
                imagecopyresampled($im, $small, 0, 0, 0, 0, $w, $h, intdiv($w, 4), intdiv($h, 4));
                imagefilter($im, IMG_FILTER_GAUSSIAN_BLUR);
                imagefilter($im, IMG_FILTER_GAUSSIAN_BLUR);
            }
            ob_start();
            imagejpeg($im, null, 92);
            self::$documentPhotos[$blur] = (string) ob_get_clean();
        }
        $path = tempnam(sys_get_temp_dir(), 'doc').'.jpg';
        file_put_contents($path, self::$documentPhotos[$blur]);

        return new UploadedFile($path, 'documento.jpg', 'image/jpeg', null, true);
    }

    /** Foto lisa de uma cor: lente tapada, parede, teto. */
    protected function plainPhoto(int $w, int $h, int $r, int $g, int $b): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
        $path = tempnam(sys_get_temp_dir(), 'plain').'.jpg';
        imagejpeg($im, $path);

        return new UploadedFile($path, 'foto.jpg', 'image/jpeg', null, true);
    }

    /**
     * Documento perto demais, com as bordas do cartão fora da moldura: fundo claro e "texto" em blocos de altura
     * desencontrada (sem linha reta que pareça a borda), na moldura inteira ou ($full = false) só no meio dela.
     */
    protected function closeUpPhoto(bool $full = true): UploadedFile
    {
        mt_srand(5);
        [$w, $h] = [1200, 760];
        [$x0, $x1, $y0, $y1] = $full ? [0, $w, 0, $h] : [$w * 0.3, $w * 0.7, $h * 0.3, $h * 0.7];
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 214, 228, 214));
        $ink = imagecolorallocate($im, 30, 34, 44);
        for ($y = (int) $y0; $y < $y1; $y += 34) {
            for ($x = (int) $x0 + mt_rand(0, 20); $x < $x1; $x += mt_rand(16, 30)) {
                $top = $y + mt_rand(-9, 9);
                imagefilledrectangle($im, $x, $top, $x + mt_rand(5, 12), $top + mt_rand(10, 18), $ink);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'close').'.jpg';
        imagejpeg($im, $path, 92);

        return new UploadedFile($path, 'documento.jpg', 'image/jpeg', null, true);
    }

    protected function capture(string $token, string $side, UploadedFile $photo, string $type = 'cnh')
    {
        return $this->post(route('signing.identity.store', $token), ['side' => $side, 'document_type' => $type, 'image' => $photo, 'meta' => json_encode(['source' => 'camera', 'auto' => true])], ['Accept' => 'application/json']);
    }

    protected function pages(string $pdf): int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pg').'.pdf';
        file_put_contents($tmp, $pdf);
        try {
            return app(PdfService::class)->inspect($tmp)['pages'];
        } finally {
            @unlink($tmp);
        }
    }

    // ---------------------------------------------------------------- preparo e envio

    public function test_prepare_sends_directly_without_fields_and_keeps_auth_only_for_signers(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p
            ->where('authMethods.signature.available', true)
            ->where('authMethods.signature.label', 'Assinatura na tela')
            ->where('authMethods.document.available', true)
            ->where('authMethods.sms.available', false)
            ->has('authMethods.sms.reason'));

        $this->sendFromPrepare($env, [
            $this->signer(),
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'sms'],
        ])->assertRedirect(route('envelopes.index', ['sender' => 'me']))->assertSessionHas('success', 'Envelope enviado para assinatura.');

        $env->refresh()->load('recipients');
        $this->assertSame('sent', $env->status);
        $this->assertSame(0, $env->fields()->count(), 'sem campos posicionados');
        $this->assertSame(['signature', null], $env->recipients->map(fn (Recipient $r) => $r->authMethod())->all());
        $this->assertNull($env->recipients[1]->getAttributes()['auth_method'], 'cópia não tem forma de autenticação');
    }

    public function test_draft_without_any_auth_method_falls_back_to_the_personal_link(): void
    {
        $env = $this->draft(User::factory()->create());
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['auth_method' => null, 'auth_methods' => []])]])->assertSessionHasNoErrors();
        $this->assertSame(['link'], $env->recipients()->first()->authMethods());
    }

    public function test_old_editor_page_and_template_send_button(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.editor', $env))->assertRedirect(route('envelopes.prepare', $env));

        $tpl = app(EnvelopeService::class)->createDraft($sender, template: true);
        $this->put(route('envelopes.update', $tpl), ['template_name' => 'Contrato padrão', 'recipients' => [['type' => 'signer', 'role_name' => 'Cliente', 'auth_method' => 'document']], 'send' => true])
            ->assertRedirect(route('templates.index'))->assertSessionHas('success', 'Modelo salvo.');
        $this->assertSame('created', $tpl->fresh()->status);
        $this->assertSame('document', $tpl->recipients()->first()->authMethod());
    }

    public function test_send_errors_for_token_without_phone_and_unavailable_methods(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'sms'])])->assertSessionHasErrors('envelope');
        $errors = session('errors')->get('envelope')[0];
        $this->assertStringContainsString('Informe o celular de Maria Teste', $errors);
        $this->assertStringContainsString('O código por SMS está indisponível', $errors);
        $this->assertSame('created', $env->fresh()->status);

        // Documento pessoal não depende do reconhecimento pelo texto (OCR): envia mesmo sem o Tesseract instalado.
        Process::fake(['*--list-langs*' => Process::result('', '', 127)]);
        Cache::forget('identity.tesseract.available');
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $this->assertSame('sent', $env->fresh()->status);
    }

    public function test_api_without_auth_method_still_requires_a_signature_field_and_with_it_does_not(): void
    {
        $user = User::factory()->create();
        [, $token] = ApiToken::issue($user, 'teste');
        $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
        $this->post('/api/v1/envelopes', ['subject' => 'Sem forma', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test']], 'send' => 1], $headers)
            ->assertStatus(422)->assertJsonFragment(['Escolha a forma de autenticação de Ana.']);
        $this->post('/api/v1/envelopes', ['subject' => 'Com forma', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'signature']], 'send' => 1], $headers)
            ->assertCreated();
        $this->assertSame('sent', Envelope::where('subject', 'Com forma')->value('status'));
    }

    public function test_api_does_not_require_the_email_of_who_receives_by_sms_or_whatsapp(): void
    {
        $this->smsReady();
        $plan = Plan::factory()->create(['max_sms_month' => 10]);
        $user = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        [, $token] = ApiToken::issue($user, 'teste');
        $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        // Recebe por SMS, sem e-mail: o envelope é criado e enviado (como na tela Preparar).
        $this->post('/api/v1/envelopes', ['subject' => 'Por SMS', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'channel' => 'sms', 'phone' => '(11) 99234-5678', 'auth_method' => 'link']], 'send' => 1], $headers)
            ->assertCreated()->assertJsonPath('data.recipients.0.email', null)->assertJsonPath('data.recipients.0.channel', 'sms');
        $this->assertSame('sent', Envelope::where('subject', 'Por SMS')->value('status'));
        $this->assertSame(1, SmsMessage::where('action', 'signing_invite')->count(), 'convite pelo SMS');

        // Pelo WhatsApp ou SMS, o obrigatório é o celular; por e-mail (o padrão), o e-mail continua obrigatório.
        $this->post('/api/v1/envelopes', ['subject' => 'Sem celular', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'channel' => 'whatsapp', 'auth_method' => 'link']]], $headers)
            ->assertStatus(422)->assertJsonPath('errors', ['recipients.0.phone' => ['Informe o celular (phone) de quem recebe pelo WhatsApp ou SMS.']]);
        $this->post('/api/v1/envelopes', ['subject' => 'Sem e-mail', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'phone' => '11992345678', 'auth_method' => 'link']]], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['recipients.0.email' => 'Informe o e-mail do destinatário ou envie pelo WhatsApp ou SMS']);
        $this->assertFalse(Envelope::whereIn('subject', ['Sem celular', 'Sem e-mail'])->exists(), 'recusados antes do rascunho');
    }

    // ---------------------------------------------------------------- assinatura na tela e folha de assinaturas

    public function test_handwritten_signature_is_draw_only_and_goes_to_the_trail_appended_to_the_document(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'signature')->where('auth.label', 'Assinatura na tela')->where('fields', []));
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('signature');
        $this->postJson(route('signing.adopt', $t), ['type' => 'style', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG, 'font' => 'Allura'])->assertStatus(422);
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t))->assertRedirect(route('signing.show', $t));

        $env->refresh();
        $this->assertSame('completed', $env->status);
        $storage = app(DocumentStorage::class);
        $this->assertGreaterThan($env->documents->sum('pages'), $this->pages($storage->get($env->final_document_path)), 'trilha de assinaturas no fim do documento');
        $this->assertSame($env->final_sha256, hash('sha256', $storage->get($env->final_document_path)));
        $this->assertTrue((bool) AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->first()->meta['trail']);
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->completed_at])->render();
        foreach (['Assinaturas', 'Histórico', 'Maria Teste', 'Autenticação', 'Assinatura desenhada na tela', 'Assinado eletronicamente', strtoupper($env->id), $env->original_sha256, 'Documento assinado eletronicamente com validade jurídica.'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('para assinar, via e-mail. Forma de autenticação: Assinatura na tela.', $html, 'o convite no histórico diz a forma de envio e de autenticação');
        // Identidade visual v2: a assinatura desenhada também vai para os anexos, com o SHA-256 da imagem; sem fotos de documento.
        $this->assertStringContainsString('Anexos de autenticação', $html);
        $this->assertStringContainsString('Assinatura desenhada · Maria Teste', $html);
        $this->assertStringNotContainsString('Documento pessoal ·', $html, 'sem documento pessoal, sem fotos nos anexos');
        $this->assertStringContainsString('(assinatura na tela)', AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->value('description'));
        $this->assertNotNull($r->fresh()->signature_hash);
        $this->assertStringContainsString('assinatura desenhada na tela', $r->fresh()->methodLabel());
    }

    public function test_trail_lists_every_participant_and_spans_pages(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $people = collect(range(1, 14))->map(fn ($i) => $this->signer(['name' => "Pessoa {$i}", 'email' => "p{$i}@teste.test", 'auth_method' => $i % 2 ? 'signature' : 'document']))->all();
        $this->put(route('envelopes.update', $env), ['subject' => 'Muitos', 'recipients' => $people])->assertSessionHasNoErrors();
        $env->recipients()->update(['status' => 'signed', 'signed_at' => now(), 'signed_ip' => '200.1.2.3', 'signature_hash' => 'ABCDEF123456']);

        $pdf = app(PdfService::class)->renderFinal($env->fresh());
        $this->assertGreaterThanOrEqual($env->documents->sum('pages') + 2, $this->pages($pdf), 'quatorze participantes e o log não cabem numa página');
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail'])->render();
        foreach (range(1, 14) as $i) {
            $this->assertStringContainsString("Pessoa {$i}", $html);
        }
        $this->assertStringContainsString('Assinado eletronicamente', $html, 'sem desenho: a marca de assinatura eletrônica');
    }

    // ---------------------------------------------------------------- token por SMS

    protected function smsReady(): void
    {
        Integration::create(['type' => 'smsmais', 'active' => true, 'credentials' => ['token' => 'tokenDaSmsMais0123456789abcdefABCDEF', 'long_sms' => true, 'webhook_token' => 'TokenSecretoDoWebhookSms1234567890abcd']]);
        app(IntegrationConfigurator::class)->apply();
        foreach (array_keys(SmsActions::ACTIONS) as $key) {
            SmsAction::create(['action' => $key, 'active' => true]);
        }
        app(SmsService::class)->forget();
        $n = 0;
        Http::fake(['smsmais.com/send' => function (HttpRequest $r) use (&$n) {
            $n++;
            $m = $r['messages'][0];

            return Http::response([['id' => 1000 + $n, 'schedule' => null, 'nome' => '', 'to' => $m['destinations'][0]['to'], 'msg' => $m['msg'], 'externalId' => $m['id']]]);
        }]);
    }

    protected function lastSmsCode(): string
    {
        $last = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'smsmais.com/send'))->last();
        preg_match('/\b(\d{6})\b/', (string) ($last?->data()['messages'][0]['msg'] ?? ''), $m);

        return $m[1] ?? '';
    }

    public function test_sms_token_is_requested_at_signing_and_confirms_the_signature(): void
    {
        $this->smsReady();
        $plan = Plan::factory()->create(['max_sms_month' => 10]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.sms.available', true));
        // Recebe por e-mail; o celular serve só para o token.
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'sms', 'phone' => '(11) 99234-5678'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $this->assertSame(['email', 'sms', '5511992345678'], [$r->channel(), $r->authMethod(), $r->phone]);
        $this->assertSame(0, SmsMessage::where('action', 'signing_invite')->count(), 'convite só por e-mail');

        $t = $r->issueToken();
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'sms')->where('auth.token.sent', false)->where('auth.token.masked', '+55 11 •••••-5678'));
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('code');

        $this->postJson(route('signing.token.send', $t))->assertOk()->assertJsonPath('sent', true);
        $code = $this->lastSmsCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertStringNotContainsString('Contrato de teste', (string) SmsMessage::where('action', 'signing_code')->latest('id')->value('body'), 'o texto padrão não leva o assunto (cabe em 160 caracteres)');

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('signing.finish', $t), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertNotSame('completed', $env->fresh()->status);
        $this->post(route('signing.finish', $t), ['code' => $code])->assertRedirect(route('signing.show', $t));

        $this->assertSame('completed', $env->fresh()->status);
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'signature_token_verified')->exists());
        $this->assertStringContainsString('confirmada por código enviado por SMS', $r->fresh()->methodLabel());
    }

    public function test_sms_token_goes_only_by_sms_mais_until_google_is_a_subprocessor(): void
    {
        $this->travelTo(Carbon::parse(LegalInfo::GOOGLE_SMS_SUBPROCESSOR_FROM.' 00:00:00', Dates::tz())->subSecond());
        $this->smsReady();
        Integration::create(['type' => FirebasePhoneAuth::INTEGRATION, 'active' => true, 'credentials' => ['api_key' => 'AIzaSyTesteTesteTesteTesteTesteTeste12', 'project_id' => 'odsign-teste', 'app_id' => '1:1234567890:web:abc123']]);
        $plan = Plan::factory()->create(['max_sms_month' => 10]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'sms', 'phone' => '(11) 99234-5678'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('smsFirebase', false));
        $this->post(route('signing.consent', $t));

        // Mesmo com o navegador pronto para o Firebase, o código sai pela SMS Mais e nada do desafio vai à tela.
        $this->postJson(route('signing.token.send', $t), [], [FirebasePhoneAuth::HEADER => '1'])->assertOk()->assertJsonPath('sent', true)->assertJsonMissingPath('firebase');
        $this->assertSame('smsmais', SmsMessage::where('action', 'signing_code')->sole()->provider);
        // A confirmação do celular (dado do próprio usuário) não espera a data: na contingência, já vai pelo Firebase.
        config(['services.phone_otp.provider' => 'firebase']);
        $this->assertSame([true, false], [app(FirebasePhoneAuth::class)->available('phone'), app(FirebasePhoneAuth::class)->available('signing')]);
        config(['services.phone_otp.provider' => 'comtele']);

        // À meia-noite de Brasília do dia publicado, o Firebase volta a valer para quem assina.
        $this->travelTo(Carbon::parse(LegalInfo::GOOGLE_SMS_SUBPROCESSOR_FROM.' 00:00:00', Dates::tz()));
        $this->assertTrue(app(FirebasePhoneAuth::class)->available('signing'));
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('smsFirebase', true));
    }

    public function test_sms_token_goes_by_firebase_on_the_web_and_the_firebase_token_signs(): void
    {
        $this->travelTo(Carbon::parse(LegalInfo::GOOGLE_SMS_SUBPROCESSOR_FROM.' 12:00:00', Dates::tz()));
        // A biblioteca do JWT usa o relógio real: acompanha a data simulada só neste teste.
        JWT::$timestamp = now()->getTimestamp();
        $this->beforeApplicationDestroyed(fn () => JWT::$timestamp = null);
        $this->smsReady();
        // Firebase ligado e as chaves do Google simuladas com uma chave RSA de teste.
        Integration::create(['type' => FirebasePhoneAuth::INTEGRATION, 'active' => true, 'credentials' => ['api_key' => 'AIzaSyTesteTesteTesteTesteTesteTeste12', 'project_id' => 'odsign-teste', 'app_id' => '1:1234567890:web:abc123']]);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $d = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Http::fake([IdTokens::FIREBASE_KEYS => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'fb', 'alg' => 'RS256', 'n' => $b64($d['n']), 'e' => $b64($d['e'])]]])]);
        $plan = Plan::factory()->create(['max_sms_month' => 10]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'sms', 'phone' => '(11) 99234-5678'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        $sent = Http::recorded();
        $res = $this->postJson(route('signing.token.send', $t), [], [FirebasePhoneAuth::HEADER => '1'])->assertOk()->assertJsonPath('sent', true);
        $this->assertSame(['signing', '+5511992345678', 'odsign-teste'], [$res->json('firebase.purpose'), $res->json('firebase.phone'), $res->json('firebase.config.projectId')]);
        $this->assertCount(count($sent), Http::recorded(), 'nada sai pela SMS Mais');
        $this->assertSame(['firebase', true], [SmsMessage::where('action', 'signing_code')->sole()->provider, SmsMessage::where('action', 'signing_code')->sole()->counts_quota]);

        $token = JWT::encode(['iss' => 'https://securetoken.google.com/odsign-teste', 'aud' => 'odsign-teste', 'sub' => 'uidSignatario', 'phone_number' => '+5511992345678', 'auth_time' => now()->getTimestamp(), 'iat' => now()->getTimestamp(), 'exp' => now()->getTimestamp() + 3600, 'firebase' => ['sign_in_provider' => 'phone']], $pem, 'RS256', 'fb');
        $this->post(route('signing.finish', $t), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->post(route('signing.finish', $t), ['code' => $token])->assertRedirect(route('signing.show', $t));
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame('delivered', SmsMessage::where('action', 'signing_code')->sole()->status);
    }

    public function test_auth_combination_rules(): void
    {
        $this->assertSame(['signature', 'document', 'sms'], Recipient::normalizeAuth(['sms', 'link', 'document', 'signature', 'sms']), 'na ordem das etapas, sem o link e sem repetir');
        $this->assertSame(['selfie', 'email'], Recipient::normalizeAuth(['whatsapp', 'email', 'selfie']), 'um código por pessoa: o primeiro da ordem');
        $this->assertSame(['link'], Recipient::normalizeAuth(['link']), 'o link vale sozinho');
        $this->assertSame([], Recipient::normalizeAuth(['inventada', null]));
    }

    public function test_several_auth_methods_run_in_order_and_all_are_checked_before_signing(): void
    {
        $this->smsReady();
        $plan = Plan::factory()->create(['max_sms_month' => 10]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draft($sender);
        // A tela manda a lista; o link pessoal com outras formas sai e o desenho vira a primeira etapa.
        $this->sendFromPrepare($env, [$this->signer(['auth_methods' => ['sms', 'document', 'link', 'signature'], 'phone' => '(11) 99234-5678'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $this->assertSame(['signature', 'document', 'sms'], $r->authMethods());
        $this->assertSame('signature', $r->authMethod());
        $this->assertSame('Assinatura na tela + Documento pessoal + Código por SMS', $r->authLabel());
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.auth_methods', ['signature', 'document', 'sms']));

        $t = $r->issueToken();
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'signature')->where('auth.methods', ['signature', 'document', 'sms'])
            ->where('auth.token.channel', 'sms')->where('auth.document.front', null));
        $this->post(route('signing.consent', $t));
        // O servidor confere todas, na ordem: desenho, documento e o código.
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('signature');
        $this->postJson(route('signing.adopt', $t), ['type' => 'style', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG, 'font' => 'Allura'])->assertStatus(422);
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('document');
        $this->capture($t, 'selfie', $this->cardPhoto('front'))->assertStatus(422);
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertOk()->assertJson(['accepted' => true]);
        $this->capture($t, 'back', $this->cardPhoto('back', 2))->assertOk()->assertJson(['accepted' => true]);
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('code');
        $this->postJson(route('signing.token.send', $t))->assertOk();
        $this->post(route('signing.finish', $t), ['code' => $this->lastSmsCode()])->assertRedirect(route('signing.show', $t));

        $this->assertSame('completed', $env->fresh()->status);
        $r->refresh();
        $evidence = (string) $r->authEvidence();
        foreach (['Assinatura desenhada na tela', 'Documento pessoal', 'Código de 6 dígitos enviado por SMS'] as $text) {
            $this->assertStringContainsString($text, $evidence);
        }
        $this->assertSame(['signature', 'document', 'sms'], AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->value('meta')['auth_methods']);
    }

    public function test_email_token_is_sent_by_email_at_signing_and_confirms_the_signature(): void
    {
        Mail::fake();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.email.available', true)->where('authMethods.email.label', 'Código por e-mail'));
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'email'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $this->assertSame('email', $r->authMethod());

        $t = $r->issueToken();
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'email')->where('auth.token.channel', 'email')->where('auth.token.sent', false)->where('auth.token.masked', 'ma***@teste.test'));
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('code');

        $this->postJson(route('signing.token.send', $t))->assertOk()->assertJsonPath('sent', true)->assertJsonPath('masked', 'ma***@teste.test');
        $code = null;
        Mail::assertSent(EnvelopeNotification::class, function (EnvelopeNotification $m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('maria@teste.test') && $m->icon === 'codigo';
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);
        Mail::assertSent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => str_contains($m->render(), (string) $code) && str_contains($m->render(), 'Contrato de teste'));
        $this->assertSame(1, EmailCode::where('subject_id', $r->id)->where('email', 'maria@teste.test')->count());
        $this->assertNotSame($code, EmailCode::where('subject_id', $r->id)->value('code_hash'), 'guardado só como hash');
        $this->postJson(route('signing.token.send', $t))->assertStatus(422);

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('signing.finish', $t), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'email_code_failed')->exists());
        $this->post(route('signing.finish', $t), ['code' => $code])->assertRedirect(route('signing.show', $t));

        $this->assertSame('completed', $env->fresh()->status);
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'email_code_sent')->exists());
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'signature_token_verified')->where('meta->channel', 'email')->exists());
        $this->assertStringContainsString('confirmada por código enviado por e-mail', $r->fresh()->methodLabel());
        $this->assertStringContainsString('ma***@teste.test', (string) $r->fresh()->authEvidence());
    }

    public function test_email_token_requires_email_as_the_delivery_channel(): void
    {
        $this->smsReady();
        $plan = Plan::factory()->create(['max_sms_month' => 10]);
        $sender = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'email', 'channel' => 'sms', 'email' => null, 'phone' => '(11) 99234-5678'])])
            ->assertSessionHasErrors('envelope');
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_personal_link_signs_with_the_link_alone(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.link.available', true)->where('authMethods.link.label', 'Link pessoal'));
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'link'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $this->assertSame('link', $r->authMethod());
        $this->assertFalse($r->usesToken());

        $t = $r->issueToken();
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'link')->missing('auth.token'));
        $this->postJson(route('signing.token.send', $t))->assertNotFound();
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors()->assertRedirect(route('signing.show', $t));

        $r->refresh();
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertNull($r->signature_path, 'nada desenhado');
        $this->assertNotNull($r->signature_hash);
        $this->assertStringContainsString('link pessoal enviado por e-mail', (string) $r->authEvidence());
    }

    // ---------------------------------------------------------------- documento pessoal

    public function test_identity_document_front_and_back_are_accepted_stored_encrypted_and_shown_only_to_the_sender(): void
    {
        // Tesseract "instalado" lendo um contrato: se o reconhecimento ainda rodasse, as fotos seriam recusadas.
        $this->fakeOcr([self::CONTRACT, self::CONTRACT, self::CONTRACT, self::CONTRACT]);
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'document')->where('auth.document.available', true)->where('auth.document.front', null)->has('auth.document.types.cnh')->has('auth.document.handoff_url'));
        $this->get(route('signing.qrcode', $t))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('document');

        $this->capture($t, 'front', $this->cardPhoto('front'))->assertOk()->assertJson(['accepted' => true, 'side' => 'front', 'recognized' => 'CNH']);
        $this->capture($t, 'back', $this->cardPhoto('back', 2))->assertOk()->assertJson(['accepted' => true, 'side' => 'back']);

        $docs = IdentityDocument::where('recipient_id', $r->id)->orderBy('id')->get();
        $this->assertSame(['front', 'back'], $docs->pluck('side')->all());
        $stored = app(DocumentStorage::class)->get($docs[0]->path);
        $this->assertStringNotContainsString("\xFF\xD8\xFF", substr($stored, 0, 16), 'arquivo cifrado no armazenamento');
        $jpeg = Crypt::decryptString($stored);
        $this->assertStringStartsWith("\xFF\xD8\xFF", $jpeg);
        $this->assertSame($docs[0]->sha256, hash('sha256', $jpeg));
        // O texto não é lido: o tipo é o escolhido por quem assina.
        Process::assertNothingRan();
        $this->assertSame([null, 'cnh'], [$docs[0]->recognized_type, $docs[0]->document_type]);
        $this->assertSame([], $docs[0]->analysis['recognition']['markers']);
        $this->assertStringContainsString('Frente do documento pessoal de Maria Teste fotografada pela câmera do navegador (tipo informado: CNH)', AuditEvent::where('action', 'identity_document_captured')->orderBy('id')->value('description'));

        $this->post(route('signing.finish', $t))->assertRedirect(route('signing.show', $t));
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $this->assertSame(2, AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->count());
        // As fotos vão para a página "Anexos de autenticação" da trilha, com o SHA-256 abreviado.
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->completed_at])->render();
        $this->assertStringContainsString('Anexos', $html);
        $this->assertStringContainsString('CNH · frente', $html);
        $this->assertStringContainsString('Documento pessoal (tipo informado: CNH): frente e verso fotografados pela câmera do navegador', $html);
        // Pela página, a foto no tamanho de sempre (a maior é só a do WhatsApp).
        $this->assertStringNotContainsString('class="img wa"', $html);
        $this->assertStringContainsString('fotografado pela câmera do navegador em', $html);
        $this->assertStringNotContainsString('reconhecid', (string) $r->fresh()->authEvidence());
        $this->assertStringContainsString(Trail::shortHash($docs[0]->sha256), $html, 'SHA-256 abreviado de cada foto');
        $this->assertStringContainsString('data:image/jpeg;base64,', $html);

        // Remetente vê as fotos (e fica registrado); outro usuário da conta, sem gerenciar o envelope, não.
        $this->actingAs($sender)->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.auth_method', 'document')->has('envelope.recipients.0.identity_documents', 2));
        $this->get(route('envelopes.identity', [$env, $docs[0]]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_viewed')->exists());
        $other = User::factory()->role('sender')->create(['account_id' => $sender->account_id]);
        $this->actingAs($other)->get(route('envelopes.identity', [$env, $docs[0]]))->assertForbidden();
    }

    public function test_identity_capture_refuses_dark_shapeless_and_blurred_photos_but_not_the_side_or_a_repeated_photo(): void
    {
        $this->fakeOcr([self::CONTRACT, self::CONTRACT]);
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $captured = fn () => AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->count();

        // Lente tapada (tela preta), parede lisa e documento fora de foco voltam com a orientação; nada é guardado e a
        // trilha não muda.
        $this->capture($t, 'front', $this->plainPhoto(240, 320, 8, 8, 8))->assertOk()
            ->assertJson(['accepted' => false, 'side' => 'front', 'reason' => 'dark', 'message' => 'A foto ficou escura. Procure um lugar mais iluminado e tente de novo.']);
        $this->capture($t, 'front', $this->plainPhoto(1200, 760, 205, 200, 192))->assertOk()
            ->assertJson(['accepted' => false, 'reason' => 'no_document', 'message' => 'Não encontramos um documento na foto. Encaixe o documento inteiro na moldura e tente de novo.']);
        $this->capture($t, 'back', $this->documentPhoto(8))->assertOk()
            ->assertJson(['accepted' => false, 'side' => 'back', 'reason' => 'blur', 'message' => 'A foto ficou tremida ou fora de foco. Segure firme, espere a imagem ficar nítida e tente de novo.']);
        $this->assertSame(0, IdentityDocument::count());
        $this->assertSame(0, $captured());

        // O texto não é lido: o verso no lugar da frente e a mesma foto nos dois lados valem (a nova substitui a do lado).
        $this->capture($t, 'front', $this->cardPhoto('back', 3))->assertOk()->assertJson(['accepted' => true, 'side' => 'front']);
        $this->capture($t, 'back', $this->cardPhoto('back', 3))->assertOk()->assertJson(['accepted' => true, 'side' => 'back']);
        $this->capture($t, 'back', $this->documentPhoto())->assertOk()->assertJson(['accepted' => true, 'side' => 'back']);
        $this->assertSame(['front', 'back'], IdentityDocument::orderBy('side', 'desc')->pluck('side')->all(), 'uma foto por lado');
        $quality = IdentityDocument::where('side', 'back')->first()->analysis['quality'];
        $this->assertGreaterThanOrEqual(2, $quality['sides']);
        $this->assertLessThan(IdDocumentService::BLUR_MAX, $quality['blur']);
        $this->assertSame(IdDocumentService::BLUR_MAX, $quality['blur_max']);
        Process::assertNothingRan();
        // Só aceita imagem.
        $this->post(route('signing.identity.store', $t), ['side' => 'back', 'document_type' => 'cnh', 'image' => $this->fixturePdf()], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post(route('signing.finish', $t))->assertRedirect(route('signing.show', $t));
        $this->assertSame('completed', $env->fresh()->status);
    }

    public function test_blur_limit_relaxes_after_two_blur_refusals_of_the_same_side(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        // Um pouco borrada (só o texto grande legível): acima do limite normal e dentro do afrouxado.
        $blur = (new ImageAnalyzer)->blur(imagecreatefromjpeg($this->documentPhoto(4)->getRealPath()));
        $this->assertGreaterThan(IdDocumentService::BLUR_MAX, $blur);
        $this->assertLessThanOrEqual(IdDocumentService::BLUR_MAX_RELAXED, $blur);

        $this->capture($t, 'front', $this->documentPhoto(4))->assertJson(['accepted' => false, 'reason' => 'blur']);
        $this->capture($t, 'back', $this->documentPhoto(4))->assertJson(['accepted' => false, 'reason' => 'blur']);
        $this->capture($t, 'front', $this->documentPhoto(4))->assertJson(['accepted' => false, 'reason' => 'blur']);
        // Depois de 2 recusas por desfoque do mesmo lado (câmera que não foca de perto), a borrada demais continua
        // voltando e a um pouco borrada passa.
        $this->capture($t, 'front', $this->documentPhoto(8))->assertJson(['accepted' => false, 'reason' => 'blur']);
        $this->capture($t, 'front', $this->documentPhoto(4))->assertJson(['accepted' => true, 'side' => 'front']);
        $this->assertSame(IdDocumentService::BLUR_MAX_RELAXED, IdentityDocument::where('side', 'front')->first()->analysis['quality']['blur_max']);
        $this->assertNull(Cache::get("identity-blur:{$r->id}:front"), 'a conta zera com a foto aceita');
        // Cada lado tem a própria conta: o verso tinha 1 recusa, então ainda volta uma vez antes de afrouxar.
        $this->capture($t, 'back', $this->documentPhoto(4))->assertJson(['accepted' => false, 'reason' => 'blur']);
        $this->capture($t, 'back', $this->documentPhoto(4))->assertJson(['accepted' => true, 'side' => 'back']);
    }

    public function test_document_bigger_than_the_frame_passes_by_the_content_spread_over_it(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        // Sem as bordas do cartão na moldura (o documento perto demais, como em 6 das 34 fotos reais até 02/12/2026),
        // vale o conteúdo espalhado por ela; o mesmo conteúdo só no meio da moldura não tem a forma de um documento.
        $this->capture($t, 'front', $this->closeUpPhoto(false))->assertJson(['accepted' => false, 'reason' => 'no_document']);
        $this->capture($t, 'front', $this->closeUpPhoto())->assertJson(['accepted' => true, 'side' => 'front']);
        $quality = IdentityDocument::where('side', 'front')->first()->analysis['quality'];
        $this->assertLessThan(2, $quality['sides']);
        $this->assertGreaterThanOrEqual(IdDocumentService::FILL_COVERAGE, $quality['coverage']);
    }

    public function test_changing_the_auth_method_in_a_correction_discards_identity_photos(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        $this->post(route('signing.consent', $t));
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertJson(['accepted' => true]);
        $path = IdentityDocument::first()->path;

        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => [$this->signer(['id' => $r->id, 'auth_method' => 'signature'])]])->assertSessionHasNoErrors();
        $this->assertSame(0, IdentityDocument::count());
        $this->assertFalse(app(DocumentStorage::class)->disk()->exists($path));
    }

    public function test_removing_the_recipient_in_a_correction_deletes_the_photo_files_too(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document']), $this->signer(['name' => 'João Teste', 'email' => 'joao@teste.test'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->where('email', 'maria@teste.test')->first()->issueToken();
        $this->post(route('signing.consent', $t));
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertJson(['accepted' => true]);
        $path = IdentityDocument::first()->path;

        // As duas pessoas saem do envelope (outra no lugar): a exclusão em massa não pode deixar a foto cifrada sem dono.
        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => [$this->signer(['name' => 'Outra Pessoa', 'email' => 'outra@teste.test'])]])->assertSessionHasNoErrors();
        $this->assertSame(['Outra Pessoa'], $env->recipients()->pluck('name')->all(), 'quem não tinha foto também sai');
        $this->assertSame(0, IdentityDocument::count());
        $this->assertFalse(app(DocumentStorage::class)->disk()->exists($path), 'arquivo apagado com o destinatário');
    }

    public function test_photo_files_survive_when_the_transaction_that_discarded_them_is_rolled_back(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        $this->post(route('signing.consent', $t));
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertJson(['accepted' => true]);
        $path = IdentityDocument::first()->path;

        try {
            DB::transaction(function () use ($r) {
                app(IdDocumentService::class)->forget($r);
                throw new \RuntimeException('falha depois de descartar as fotos');
            });
        } catch (\RuntimeException) {
            // a correção não foi gravada
        }
        // O registro volta com o rollback; o arquivo não pode ter saído antes do commit (a trilha não o leria).
        $this->assertSame(1, IdentityDocument::count());
        $this->assertTrue(app(DocumentStorage::class)->disk()->exists($path));
        $this->assertStringStartsWith("\xFF\xD8\xFF", app(IdDocumentService::class)->read(IdentityDocument::first()));
    }

    public function test_identity_capture_requires_the_term_and_refuses_oversized_images_before_decoding(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();

        // Sem o aceite do termo (que avisa que as fotos vão para a trilha), nada é guardado.
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertStatus(422)->assertJsonValidationErrors('consent');
        $this->assertSame(0, IdentityDocument::count());
        $this->post(route('signing.consent', $t));

        // PNG pequeno que declara 20000 × 20000 px: recusado pelo cabeçalho, sem o GD abrir a imagem.
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $path = tempnam(sys_get_temp_dir(), 'big').'.png';
        file_put_contents($path, "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0)).$chunk('IDAT', (string) gzcompress(str_repeat("\0", 64))).$chunk('IEND', ''));
        $this->capture($t, 'front', new UploadedFile($path, 'front.png', 'image/png', null, true))->assertStatus(422)
            ->assertJsonValidationErrors('image')->assertJsonPath('errors.image.0', 'A foto enviada tem resolução maior que a aceita. Fotografe de novo pela câmera desta página.');

        $this->capture($t, 'front', $this->cardPhoto('front'))->assertOk()->assertJson(['accepted' => true]);
    }

    public function test_identity_photos_are_not_shown_in_the_superadmin_acessar_como(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        $this->post(route('signing.consent', $t));
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertJson(['accepted' => true]);
        $doc = IdentityDocument::first();
        $viewed = fn () => AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_viewed')->count();

        // Superadmin acessando como o remetente: a visualização entraria na trilha em nome dele.
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($sender)->withSession(['impersonator_id' => $admin->id]);
        $this->get(route('envelopes.show', $env))->assertOk()->assertInertia(fn ($p) => $p->where('envelope.recipients.0.auth_method', 'document')->where('envelope.recipients.0.identity_documents', []));
        $this->get(route('envelopes.identity', [$env, $doc]))->assertForbidden();
        $this->assertSame(0, $viewed());

        // O próprio remetente continua vendo (e a visualização fica na trilha).
        session()->forget('impersonator_id');
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->has('envelope.recipients.0.identity_documents', 1));
        $this->get(route('envelopes.identity', [$env, $doc]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(1, $viewed());
    }

    public function test_document_is_unavailable_when_switched_off_for_the_account_without_blaming_the_plan(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.document.available', true)->where('authMethods.document.reason', null));

        // Funcionalidade de base (em todos os planos): só o Superadmin a desliga, para a conta ou para a pessoa. O motivo
        // não pode mandar o cliente trocar de plano.
        FeatureOverride::create(['feature_key' => 'auth_document', 'scope' => 'account', 'scope_id' => $sender->account_id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.document.available', false)->where('authMethods.document.reason', 'não está liberada para a sua conta.'));
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasErrors('envelope');
        $this->assertStringContainsString('A autenticação por documento pessoal está indisponível: não está liberada para a sua conta. Escolha outra forma de autenticação.', session('errors')->get('envelope')[0]);
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_identity_capture_and_qr_code_only_while_the_document_signer_can_still_sign(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document']), $this->signer(['name' => 'João Teste', 'email' => 'joao@teste.test'])])->assertSessionHasNoErrors();
        $maria = $env->recipients()->where('email', 'maria@teste.test')->first();
        $joao = $env->recipients()->where('email', 'joao@teste.test')->first();
        [$tm, $tj] = [$maria->issueToken(), $joao->issueToken()];
        auth()->logout();

        // Quem assina de outra forma (na tela) não tem câmera do documento nem QR Code.
        $this->post(route('signing.consent', $tj));
        $this->capture($tj, 'front', $this->cardPhoto('front'))->assertNotFound();
        $this->get(route('signing.qrcode', $tj))->assertNotFound();
        $this->assertSame(0, IdentityDocument::count());

        $this->post(route('signing.consent', $tm));
        $this->capture($tm, 'front', $this->cardPhoto('front'))->assertOk()->assertJson(['accepted' => true]);
        $this->capture($tm, 'back', $this->cardPhoto('back', 2))->assertOk()->assertJson(['accepted' => true]);
        $this->post(route('signing.finish', $tm))->assertRedirect(route('signing.show', $tm));
        $this->assertSame('signed', $maria->fresh()->status);
        $front = IdentityDocument::where('recipient_id', $maria->id)->where('side', 'front')->sole();

        // Depois de assinar, as fotos que autenticaram a assinatura não mudam mais, e o QR Code sai do ar.
        $this->capture($tm, 'front', $this->cardPhoto('back', 4))->assertStatus(422)->assertJsonValidationErrors('envelope');
        $this->assertSame([$front->id, $front->sha256], [IdentityDocument::where('recipient_id', $maria->id)->where('side', 'front')->sole()->id, $front->fresh()->sha256]);
        $this->get(route('signing.qrcode', $tm))->assertNotFound();
        $this->assertSame(2, AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->count());
    }

    public function test_identity_photo_is_served_only_through_its_own_envelope(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        $this->post(route('signing.consent', $t));
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertJson(['accepted' => true]);
        $doc = IdentityDocument::sole();

        // Outro envelope do mesmo remetente (que ele gerencia): a foto não sai por ele, e nada entra na trilha.
        $other = $this->draft($sender);
        $this->get(route('envelopes.identity', [$other, $doc]))->assertNotFound();
        $this->assertSame(0, AuditEvent::where('action', 'identity_document_viewed')->count());
    }

    public function test_document_attempts_are_limited_per_signer(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'document'])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        for ($i = 0; $i < IdDocumentService::MAX_ATTEMPTS; $i++) {
            RateLimiter::hit("identity-capture:{$r->id}", 3600);
        }
        $this->capture($t, 'front', $this->cardPhoto('front'))->assertOk()->assertJson(['accepted' => false, 'side' => 'front', 'reason' => 'rate_limit'])
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Muitas tentativas seguidas.'));
        $this->assertSame(0, IdentityDocument::count(), 'nada guardado além do limite');
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->count());
    }

    // ---------------------------------------------------------------- downloads do envelope concluído

    public function test_completed_envelope_offers_signed_original_and_full_trail_downloads(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t));
        $env->refresh();
        $this->assertSame('completed', $env->status);

        // Quem assina (pelo link): documento assinado = bytes exatos do contrato final (documento + trilha).
        $signed = $this->get(route('signing.download', [$t, 'signed']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame($env->final_sha256, hash('sha256', $signed->getContent()));
        $this->assertSame('attachment; filename="contrato-ODSign.pdf"', $signed->headers->get('content-disposition'), 'o nome do documento original com -ODSign');
        $original = $this->get(route('signing.download', [$t, 'original']))->assertOk()->getContent();
        $this->assertSame($env->documents->first()->sha256, hash('sha256', $original), 'o original é o arquivo enviado, sem a trilha');
        $zip = $this->get(route('signing.download', [$t, 'package']))->assertOk()->assertHeader('content-type', 'application/zip')->getContent();
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $zip);
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($path));
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = $archive->getNameIndex($i);
        }
        $this->assertSame(['contrato-ODSign.pdf', 'contrato-de-teste-original.pdf', 'contrato-de-teste-comprovante.pdf', 'LEIA-ME.txt'], $names);
        $this->assertSame($signed->getContent(), $archive->getFromName('contrato-ODSign.pdf'));
        $this->assertStringContainsString('documento + trilha de assinaturas no fim', $archive->getFromName('LEIA-ME.txt'));
        $archive->close();

        // Remetente e API: os mesmos três.
        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'signed']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('envelopes.download', [$env, 'original']))->assertOk();
        $this->get(route('envelopes.download', [$env, 'package']))->assertOk()->assertHeader('content-type', 'application/zip');
        [, $api] = ApiToken::issue($sender, 'teste');
        $this->withToken($api)->get('/api/v1/envelopes/'.$env->id.'/documents/signed')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->withToken($api)->get('/api/v1/envelopes/'.$env->id.'/documents/original')->assertOk();
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'downloaded')->where('description', 'like', '%(signed)')->exists());
    }

    /** Documento assinado é o arquivo gravado na conclusão, o que a verificação pública confere, também sem a trilha dentro dele. */
    public function test_envelopes_completed_before_the_trail_download_the_signed_document_as_it_was_stored(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t));
        $env->refresh();
        // Como se tivesse sido concluído antes: sem a marca da trilha embutida.
        AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->update(['meta' => null]);
        $signed = $this->actingAs($sender)->get(route('envelopes.download', [$env, 'signed']))->assertOk()->getContent();
        $this->assertSame($env->final_sha256, hash('sha256', $signed));
    }

    // ---------------------------------------------------------------- reconhecimento (sem OCR)

    public function test_classifier_recognizes_brazilian_ids_and_rejects_other_text(): void
    {
        $c = new IdDocumentClassifier;
        $front = $c->classify(self::CNH_FRONT);
        $this->assertSame([true, 'front', 'cnh'], [$front['document'], $front['side'], $front['type']]);
        $back = $c->classify(self::CNH_BACK);
        $this->assertSame([true, 'back'], [$back['document'], $back['side']]);

        $rg = $c->classify("REGISTRO GERAL 12.345.678-9 DATA DE EXPEDIÇÃO 05/06/2010\nNOME\nFILIAÇÃO\nNATURALIDADE\nDATA DE NASCIMENTO\nDOC. ORIGEM\nCPF\nASSINATURA DO DIRETOR\nLEI Nº 7.116 DE 29/08/83");
        $this->assertSame([true, 'back', 'rg'], [$rg['document'], $rg['side'], $rg['type']]);
        // Leitura com erros de OCR ainda reconhece os cabeçalhos longos.
        $noisy = $c->classify("REPUBL1CA FEDERATIVA D0 BRASIL\nCARTEIRA DE IDENTlDADE\nASSINATURA DO TITULAR");
        $this->assertTrue($noisy['document']);
        $mrz = $c->classify("FILIAÇÃO\nIDBRA1234567893<<<<<<<<<<<<<<<\n8505040F3405046BRA<<<<<<<<<<<6\nSANTOS<<MARIA<APARECIDA<<<<<<<");
        $this->assertSame(['td1', true, 'back'], [$mrz['mrz'], $mrz['document'], $mrz['side']]);

        foreach ([self::CONTRACT, 'VISA 1234 5678 9012 3456 VALID THRU 10/30', '', 'Nome: Maria. CPF: 123.456.789-09. Data de nascimento: 04/05/1985. Validade: 10/10/2030.'] as $text) {
            $this->assertFalse($c->classify($text)['document'], "não é documento: {$text}");
        }
    }

    public function test_image_analyzer_finds_card_edges(): void
    {
        $an = new ImageAnalyzer;
        $q = $an->analyze(imagecreatefromjpeg($this->cardPhoto('front')->getRealPath()));
        $this->assertGreaterThanOrEqual(3, $q['sides']);
        $this->assertGreaterThan(60, $q['sharpness']);
        $this->assertGreaterThan(0.01, $q['density']);
        $this->assertGreaterThanOrEqual(10, $q['coverage']);
        // Parede lisa: nenhuma borda do cartão nem conteúdo na moldura.
        $wall = $an->analyze(imagecreatefromjpeg($this->plainPhoto(1200, 760, 205, 200, 192)->getRealPath()), tolerant: true);
        $this->assertSame([0, 0], [$wall['sides'], $wall['coverage']]);
    }

    public function test_image_analyzer_blur_grows_with_the_blur_and_not_with_the_amount_of_detail(): void
    {
        $an = new ImageAnalyzer;
        $blur = fn (UploadedFile $photo) => $an->blur(imagecreatefromjpeg($photo->getRealPath()));
        [$sharp, $soft, $heavy] = [$blur($this->documentPhoto()), $blur($this->documentPhoto(4)), $blur($this->documentPhoto(8))];
        $this->assertLessThan(0.3, $sharp);
        $this->assertTrue($sharp < $soft && $soft < $heavy, "desfoque crescente: {$sharp}, {$soft}, {$heavy}");
        $this->assertGreaterThan(IdDocumentService::BLUR_MAX_RELAXED, $heavy);
        // Nítido com pouco detalhe fino (verso só com blocos de texto e um QR): também abaixo do limite.
        $this->assertLessThan(IdDocumentService::BLUR_MAX, $blur($this->cardPhoto('back', 2)));
        // Área lisa: nada a medir, conta como borrada.
        $this->assertSame(1.0, $blur($this->plainPhoto(1200, 760, 205, 200, 192)));
    }
}
