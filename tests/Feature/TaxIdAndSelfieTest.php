<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Identity\CardFinder;
use App\Services\Identity\FaceDetector;
use App\Services\Identity\IdDocumentService;
use App\Services\Storage\DocumentStorage;
use App\Support\TaxId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * CPF ou CNPJ antes de assinar (opção marcada por padrão em Preparar) e a forma de autenticação "Selfie com
 * documento" (câmera frontal, rosto na moldura oval e documento ao lado). As selfies dos testes são desenhadas com GD:
 * rostos sombreados que o detector reconhece, sem foto de pessoa real no repositório. O OCR é simulado.
 */
class TaxIdAndSelfieTest extends TestCase
{
    use TestPlans;

    protected const CNH_FRONT = "REPÚBLICA FEDERATIVA DO BRASIL\nMINISTÉRIO DA INFRAESTRUTURA\nDEPARTAMENTO NACIONAL DE TRÂNSITO\nCARTEIRA NACIONAL DE HABILITAÇÃO\nNOME\nMARIA DA SILVA\nCPF 123.456.789-09\nDATA NASCIMENTO 04/05/1985";

    /** Selfie desenhada: 640 × 450, como o recorte das molduras que a página envia (rosto à direita, documento à esquerda). */
    protected const GUIDES = ['face' => [0.55, 0.06, 0.36, 0.86], 'card' => [0.0625, 0.422, 0.328, 0.293]];

    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env;
    }

    protected function sendFromPrepare(Envelope $env, array $recipients)
    {
        return $this->put(route('envelopes.update', $env), ['subject' => 'Contrato de teste', 'recipients' => $recipients, 'send' => true]);
    }

    protected function signer(array $extra = []): array
    {
        return array_replace(['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => true], $extra);
    }

    /** Tesseract "instalado" e, a cada leitura, o próximo texto da lista; sem lista, nada lido. */
    protected function fakeOcr(array $texts = []): void
    {
        $reads = Process::sequence();
        foreach ($texts as $t) {
            $reads->push(Process::result($t));
        }
        Process::fake([
            '*--list-langs*' => Process::result("List of available languages (3):\neng\nosd\npor\n"),
            '*stdout*' => $reads->dontFailWhenEmpty(),
        ]);
        Cache::forget('identity.tesseract.available');
    }

    protected function noOcr(): void
    {
        Process::fake(['*' => Process::result('', '', 127)]);
        Cache::forget('identity.tesseract.available');
    }

    /** Rosto sombreado (órbitas e sobrancelhas escuras, ponte do nariz clara, boca), desfocado como numa foto. */
    protected function drawFace(\GdImage $im, int $cx, int $cy, int $s, int $blur = 8): void
    {
        $w = (int) ceil($s * 1.6);
        $h = (int) ceil($s * 1.8);
        $f = imagecreatetruecolor($w, $h);
        imagefill($f, 0, 0, imagecolorat($im, max(0, min(imagesx($im) - 1, $cx)), max(0, min(imagesy($im) - 1, $cy))));
        $ox = $w / 2;
        $oy = $h / 2;
        $c = fn ($r, $g, $b) => imagecolorallocate($f, $r, $g, $b);
        imagefilledellipse($f, (int) $ox, (int) ($oy - 0.2 * $s), (int) (1.06 * $s), (int) (0.95 * $s), $c(50, 36, 30));
        imagefilledellipse($f, (int) $ox, (int) ($oy + 0.02 * $s), (int) (0.84 * $s), (int) (1.1 * $s), $c(196, 150, 122));
        imagefilledellipse($f, (int) $ox, (int) ($oy - 0.02 * $s), (int) (0.62 * $s), (int) (0.9 * $s), $c(214, 170, 140));
        foreach ([-1, 1] as $k) {
            $ex = $ox + $k * 0.19 * $s;
            $ey = $oy - 0.1 * $s;
            imagefilledellipse($f, (int) $ex, (int) $ey, (int) (0.26 * $s), (int) (0.14 * $s), $c(150, 105, 85));
            imagefilledellipse($f, (int) $ex, (int) $ey, (int) (0.15 * $s), (int) (0.07 * $s), $c(50, 35, 30));
            imagefilledrectangle($f, (int) ($ex - 0.13 * $s), (int) ($ey - 0.15 * $s), (int) ($ex + 0.13 * $s), (int) ($ey - 0.11 * $s), $c(60, 42, 34));
        }
        imagefilledrectangle($f, (int) ($ox - 0.04 * $s), (int) ($oy - 0.12 * $s), (int) ($ox + 0.04 * $s), (int) ($oy + 0.12 * $s), $c(225, 184, 155));
        imagefilledellipse($f, (int) $ox, (int) ($oy + 0.16 * $s), (int) (0.2 * $s), (int) (0.07 * $s), $c(150, 105, 85));
        imagefilledellipse($f, (int) $ox, (int) ($oy + 0.31 * $s), (int) (0.3 * $s), (int) (0.08 * $s), $c(120, 65, 60));
        for ($i = 0; $i < $blur; $i++) {
            imagefilter($f, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imagecopy($im, $f, (int) ($cx - $ox), (int) ($cy - $oy), 0, 0, $w, $h);
    }

    /**
     * Selfie como a página envia (quadro sem espelhar, recorte das molduras). $face: lado do rosto em pixels (0 = sem
     * rosto); $card: documento ao lado, com a foto do titular e linhas de texto; $dim: escurece a foto toda.
     */
    protected function selfiePhoto(int $face = 200, bool $card = true, int $dim = 0, int $tilt = 0): UploadedFile
    {
        mt_srand(7);
        $im = imagecreatetruecolor(640, 450);
        imagefill($im, 0, 0, imagecolorallocate($im, 192, 196, 204));
        if ($face) {
            $this->drawFace($im, 450, 215, $face);
        }
        if ($tilt) {
            // Só o rosto está desenhado: gira em torno dele e recorta de volta no mesmo lugar.
            $bg = imagecolorallocate($im, 192, 196, 204);
            $head = imagecrop($im, ['x' => 275, 'y' => 40, 'width' => 350, 'height' => 350]);
            $head = imagerotate($head, $tilt, $bg);
            imagefill($im, 0, 0, $bg);
            imagefilledrectangle($im, 0, 0, 639, 449, $bg);
            imagecopy($im, $head, 450 - intdiv(imagesx($head), 2), 215 - intdiv(imagesy($head), 2), 0, 0, imagesx($head), imagesy($head));
        }
        if ($card) {
            imagefilledrectangle($im, 40, 190, 250, 322, imagecolorallocate($im, 214, 232, 214));
            imagefilledrectangle($im, 52, 204, 108, 274, imagecolorallocate($im, 120, 120, 125));
            $this->drawFace($im, 80, 238, 46, 2);
            $ink = imagecolorallocate($im, 25, 30, 40);
            for ($y = 210; $y < 300; $y += 14) {
                for ($x = 120; $x < 236; $x += mt_rand(10, 18)) {
                    imagefilledrectangle($im, $x, $y, $x + mt_rand(4, 8), $y + mt_rand(5, 8), $ink);
                }
            }
        }
        if ($dim) {
            imagefilter($im, IMG_FILTER_BRIGHTNESS, -$dim);
        }
        $path = tempnam(sys_get_temp_dir(), 'selfie').'.jpg';
        imagejpeg($im, $path, 90);

        return new UploadedFile($path, 'selfie.jpg', 'image/jpeg', null, true);
    }

    protected function captureSelfie(string $token, UploadedFile $photo, string $type = 'cnh', array $guides = self::GUIDES)
    {
        return $this->post(route('signing.identity.store', $token), [
            'side' => 'selfie', 'document_type' => $type, 'image' => $photo,
            'meta' => json_encode(['source' => 'camera', 'auto' => false, 'facing' => 'user', 'mirrored' => true, 'guides' => $guides, 'layout' => 'left']),
        ], ['Accept' => 'application/json']);
    }

    // ---------------------------------------------------------------- CPF ou CNPJ

    public function test_tax_id_accepts_cpf_and_cnpj_including_the_alphanumeric_one(): void
    {
        $this->assertTrue(TaxId::valid('123.456.789-09'));
        $this->assertTrue(TaxId::valid('12345678909'));
        $this->assertFalse(TaxId::valid('123.456.789-00'), 'dígito verificador errado');
        $this->assertFalse(TaxId::valid('111.111.111-11'), 'números repetidos');
        $this->assertTrue(TaxId::valid('11.222.333/0001-81'));
        $this->assertFalse(TaxId::valid('11.222.333/0001-82'));
        // Exemplo da Receita Federal para o CNPJ alfanumérico (IN RFB 2.229/2024).
        $this->assertTrue(TaxId::valid('12.ABC.345/01DE-35'));
        $this->assertTrue(TaxId::valid('12abc34501de35'));
        $this->assertFalse(TaxId::valid('12.ABC.345/01DE-36'));
        $this->assertFalse(TaxId::valid('1234'));
        $this->assertSame('123.456.789-09', TaxId::format('12345678909'));
        $this->assertSame('12.ABC.345/01DE-35', TaxId::format('12abc34501de35'));
        $this->assertSame('•••.456.789-••', TaxId::mask('12345678909'));
        $this->assertSame('CNPJ', TaxId::label('11222333000181'));
    }

    public function test_prepare_saves_the_cpf_option_only_for_signers_and_templates_copy_it_without_the_number(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.selfie.label', 'Selfie com documento')->where('authMethods.selfie.available', true));
        $this->put(route('envelopes.update', $env), ['subject' => 'Opção do CPF', 'recipients' => [
            $this->signer(),
            $this->signer(['name' => 'Sem CPF', 'email' => 'estrangeiro@teste.test', 'require_tax_id' => false]),
            ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 1, 'channel' => 'email', 'require_tax_id' => true],
        ]])->assertSessionHasNoErrors();
        $rs = $env->recipients()->orderBy('id')->get();
        $this->assertSame([true, false, null], $rs->map(fn (Recipient $r) => $r->require_tax_id)->all(), 'cópia não assina: sem a opção');
        $this->assertSame([true, false, false], $rs->map(fn (Recipient $r) => $r->requiresTaxId())->all());
        // Presenter (tela do envelope e API).
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.require_tax_id', true)->where('envelope.recipients.0.tax_id', null)->where('envelope.recipients.2.require_tax_id', null));

        $rs[0]->update(['tax_id' => '12345678909']);
        $copy = app(EnvelopeService::class)->duplicate($env->fresh(), $sender, asTemplate: true);
        $copied = $copy->recipients()->orderBy('id')->first();
        $this->assertTrue($copied->require_tax_id, 'o modelo leva a opção');
        $this->assertNull($copied->tax_id, 'o número de quem assinou o original nunca é copiado');
    }

    public function test_signer_types_a_valid_cpf_before_signing_and_it_goes_to_the_trail(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('taxId.value', null)->where('auth.method', 'link'));
        // O número só é guardado depois do aceite do termo (que avisa que ele vai para a trilha).
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '123.456.789-09'])->assertStatus(422)->assertJsonValidationErrors('consent');
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors(['tax_id' => 'Informe seu CPF ou CNPJ para assinar.']);
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '123.456.789-00'])->assertStatus(422)->assertJsonPath('errors.tax_id.0', 'CPF inválido. Confira os números e digite de novo.');
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '1234567'])->assertStatus(422)->assertJsonPath('errors.tax_id.0', 'O CPF tem 11 números. Confira e digite de novo.');
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '123.456.789-09'])->assertOk()->assertExactJson(['value' => '•••.456.789-••', 'kind' => 'cpf']);
        $this->assertSame('12345678909', $r->fresh()->tax_id, 'guardado sem pontuação');
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '12345678909'])->assertOk();
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'tax_id_informed')->count(), 'o mesmo número não é registrado de novo');
        $this->assertSame('Maria Teste informou o CPF •••.456.789-•• para assinar', AuditEvent::where('envelope_id', $env->id)->where('action', 'tax_id_informed')->value('description'));
        // O link pode ser aberto por mais de uma pessoa: a página mostra o número como o histórico da trilha.
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('taxId.value', '•••.456.789-••')->where('taxId.kind', 'cpf'));

        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors()->assertRedirect(route('signing.show', $t));
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $html = view('pdf.certificate', ['envelope' => $env, 'mode' => 'trail', 'completedAt' => $env->completed_at])->render();
        $this->assertStringContainsString('<span class="k">CPF:</span> 123.456.789-09', $html, 'o número completo em Assinaturas');
        $this->assertMatchesRegularExpression('#assinou o envelope[^<]*<div class="st">[^<]*CPF informado \d{2}:\d{2}:\d{2}#', $html, 'na trilha, junto da assinatura, sem o número');
        $html = view('pdf.certificate', ['envelope' => $env, 'mode' => 'certificate'])->render();
        $this->assertStringContainsString('<b>Maria Teste </b>informou o CPF •••.456.789-•• para assinar.', $html, 'no histórico do comprovante, parcialmente oculto');
        $this->assertMatchesRegularExpression('#informou o CPF •••\.456\.789-•• para assinar\.</td><td class="ip">[0-9a-f.:]+</td>#', $html, 'com o IP na coluna própria');
        $this->assertStringContainsString('CPF informado antes de assinar', $r->fresh()->methodLabel());
        // A verificação pública mostra o método ("CPF informado"), nunca o número.
        $this->get(route('verify.show', $env->final_sha256))->assertOk()->assertSee('CPF informado antes de assinar')->assertDontSee('123.456.789-09')->assertDontSee('12345678909');
    }

    public function test_a_witness_informs_the_cpf_and_never_a_cnpj(): void
    {
        $env = $this->draft(User::factory()->create());
        $this->sendFromPrepare($env, [$this->signer(['sign_as' => ['witness']])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '11.222.333/0001-81'])->assertStatus(422)->assertJsonPath('errors.tax_id.0', 'Testemunha assina com o CPF. Digite o seu CPF.');
        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '112223330001'])->assertStatus(422)->assertJsonPath('errors.tax_id.0', 'O CPF tem 11 números. Confira e digite de novo.');
        $this->assertNull($r->fresh()->tax_id);

        // O CNPJ guardado antes desta regra não serve para concluir: a página pede o CPF.
        $r->update(['tax_id' => '11222333000181']);
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('taxId.value', null)->where('taxId.kind', null)->where('signAs.witness', true));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors(['tax_id' => 'Informe seu CPF para assinar.']);

        $this->postJson(route('signing.tax-id', $t), ['tax_id' => '123.456.789-09'])->assertOk();
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        $this->assertSame('completed', $env->fresh()->status);
    }

    public function test_cnpj_with_letters_is_accepted_and_the_option_off_or_legacy_recipients_are_not_asked(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(), $this->signer(['name' => 'Sem CPF', 'email' => 'sem@teste.test', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        [$a, $b] = $env->recipients()->orderBy('id')->get()->all();
        $ta = $a->issueToken();
        $tb = $b->issueToken();
        auth()->logout();

        $this->post(route('signing.consent', $ta));
        $this->postJson(route('signing.tax-id', $ta), ['tax_id' => '12.abc.345/01de-35'])->assertOk()->assertExactJson(['value' => '12.ABC.•••/••••-35', 'kind' => 'cnpj']);
        $this->assertSame('12ABC34501DE35', $a->fresh()->tax_id);

        // Sem a opção: nada perguntado e a rota não existe para ela.
        $this->get(route('signing.show', $tb))->assertInertia(fn ($p) => $p->where('taxId', null));
        $this->post(route('signing.consent', $tb));
        $this->postJson(route('signing.tax-id', $tb), ['tax_id' => '123.456.789-09'])->assertNotFound();
        $this->post(route('signing.finish', $tb))->assertSessionHasNoErrors();

        // Destinatário anterior à opção (nulo) também assina sem a pergunta.
        $legacy = $env->recipients()->create(['type' => 'signer', 'name' => 'Antigo', 'email' => 'antigo@teste.test', 'routing_order' => 1, 'auth_method' => 'link']);
        $this->assertNull($legacy->fresh()->require_tax_id);
        $this->assertFalse($legacy->fresh()->requiresTaxId());
    }

    public function test_correction_that_resets_the_signer_or_turns_the_option_off_clears_the_number(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer()])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $r->update(['tax_id' => '12345678909']);
        $env->update(['status' => 'correct']);

        // Mesma pessoa, sem mudanças: o número continua.
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id])]])->assertSessionHasNoErrors();
        $this->assertSame('12345678909', $r->fresh()->tax_id);
        // Outra pessoa (e-mail trocado): o número da anterior sai.
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'email' => 'outra@teste.test'])]])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->tax_id);
        $r->update(['tax_id' => '12345678909']);
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'email' => 'outra@teste.test', 'require_tax_id' => false])]])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->tax_id, 'sem a opção, o número não fica guardado');
    }

    public function test_api_accepts_the_option_and_leaves_it_off_by_default(): void
    {
        $user = User::factory()->create();
        [, $token] = ApiToken::issue($user, 'teste');
        $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
        $this->post('/api/v1/envelopes', ['subject' => 'Com CPF', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'selfie', 'require_tax_id' => 1], ['name' => 'Bia', 'email' => 'bia@teste.test', 'auth_method' => 'link']]], $headers)
            ->assertCreated()->assertJsonPath('data.recipients.0.require_tax_id', true)->assertJsonPath('data.recipients.0.auth_method', 'selfie')->assertJsonPath('data.recipients.1.require_tax_id', null);
    }

    // ---------------------------------------------------------------- selfie com documento

    public function test_face_detector_finds_the_face_even_tilted_and_nothing_in_a_photo_without_one(): void
    {
        $detector = app(FaceDetector::class);
        $this->assertTrue($detector->available());
        foreach ([0, -34, 20] as $tilt) {
            $faces = $detector->detect(imagecreatefromjpeg($this->selfiePhoto(tilt: $tilt)->getRealPath()));
            $this->assertCount(1, $faces, 'o rosto da pessoa');
            $this->assertEqualsWithDelta(450, $faces[0]['x'], 25);
            $this->assertEqualsWithDelta(215, $faces[0]['y'], 25);
            $this->assertEqualsWithDelta(200, $faces[0]['size'], 40);
        }
        $this->assertSame([], $detector->detect(imagecreatefromjpeg($this->selfiePhoto(face: 0)->getRealPath())));

        $blank = imagecreatetruecolor(640, 450);
        imagefill($blank, 0, 0, imagecolorallocate($blank, 190, 196, 205));
        $this->assertSame([], $detector->detect($blank));
    }

    public function test_selfie_with_document_is_checked_stored_encrypted_attached_to_the_trail_and_shown_to_the_sender(): void
    {
        $this->fakeOcr([self::CNH_FRONT]);
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $this->assertSame('selfie', $r->authMethod());
        $t = $r->issueToken();
        auth()->logout();

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.method', 'selfie')->where('auth.label', 'Selfie com documento')
            ->where('auth.selfie.available', true)->where('auth.selfie.photo', null)->has('auth.selfie.types.cnh')->has('auth.selfie.handoff_url')->missing('auth.document'));
        $this->get(route('signing.qrcode', $t))->assertOk();
        // Antes do aceite do termo, nada é guardado.
        $this->captureSelfie($t, $this->selfiePhoto())->assertStatus(422)->assertJsonValidationErrors('consent');
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasErrors(['selfie' => 'Tire a selfie segurando o seu documento para concluir.']);
        // Só a foto única da selfie: frente e verso são do documento pessoal.
        $this->post(route('signing.identity.store', $t), ['side' => 'front', 'document_type' => 'cnh', 'image' => $this->selfiePhoto()], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('side');

        $this->captureSelfie($t, $this->selfiePhoto())->assertOk()->assertJson(['accepted' => true, 'side' => 'selfie', 'recognized' => 'CNH']);
        $doc = IdentityDocument::where('recipient_id', $r->id)->sole();
        $this->assertSame('selfie', $doc->side);
        $this->assertSame('cnh', $doc->recognized_type, 'o OCR leu o texto oficial do documento');
        $this->assertGreaterThan(0.25, $doc->analysis['face']['size'], 'posição e tamanho do rosto em frações da foto');
        $this->assertTrue($doc->analysis['card']['present']);
        $this->assertSame('guide', $doc->analysis['card']['source'], 'o documento foi achado na moldura informada pela página');
        $this->assertArrayNotHasKey('text', $doc->analysis['recognition'], 'o texto lido não é guardado');
        $stored = app(DocumentStorage::class)->get($doc->path);
        $this->assertStringNotContainsString("\xFF\xD8\xFF", substr($stored, 0, 16), 'cifrada no armazenamento');
        $this->assertSame($doc->sha256, hash('sha256', Crypt::decryptString($stored)));
        $this->assertStringContainsString('Selfie de Maria Teste com o documento pessoal tirada pela câmera frontal', AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->value('description'));

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('auth.selfie.photo.recognized', 'CNH'));
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors()->assertRedirect(route('signing.show', $t));
        $env->refresh();
        $this->assertSame('completed', $env->status);
        $html = view('pdf.certificate', ['envelope' => $env, 'mode' => 'trail', 'completedAt' => $env->completed_at])->render();
        foreach (['Selfie com o documento pessoal (CNH reconhecido pelo texto impresso)', 'Selfie com documento · ', 'Selfie · CNH', 'tirada pela câmera frontal do navegador'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('CNH reconhecido pelo texto impresso', (string) $r->fresh()->authEvidence());

        // O remetente vê a selfie; cada visualização entra na trilha.
        $this->actingAs($sender);
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.identity_documents.0.side', 'selfie')->where('envelope.recipients.0.identity_documents.0.side_label', 'Selfie com documento'));
        $this->get(route('envelopes.identity', [$env->id, $doc->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Content-Disposition', 'inline; filename="selfie-com-documento.jpg"');
        $this->assertStringContainsString('visualizou a selfie com o documento pessoal de Maria Teste', AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_viewed')->value('description'));
    }

    public function test_selfie_is_refused_without_face_with_a_small_face_or_without_the_document(): void
    {
        $this->noOcr();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        $this->captureSelfie($t, $this->selfiePhoto(face: 0))->assertOk()->assertJson(['accepted' => false, 'reason' => 'no_face']);
        $this->captureSelfie($t, $this->selfiePhoto(face: 80))->assertOk()->assertJson(['accepted' => false, 'reason' => 'face_small']);
        $this->captureSelfie($t, $this->selfiePhoto(card: false))->assertOk()->assertJson(['accepted' => false, 'reason' => 'no_document']);
        $this->captureSelfie($t, $this->selfiePhoto(dim: 200))->assertOk()->assertJson(['accepted' => false, 'reason' => 'dark']);
        $this->assertSame(0, IdentityDocument::count(), 'fotos recusadas não são guardadas');
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->count(), 'tentativas não entram na trilha');

        // Sem o OCR instalado, a selfie com rosto e documento é aceita (o texto é um extra).
        $this->captureSelfie($t, $this->selfiePhoto(), 'rg')->assertOk()->assertJson(['accepted' => true]);
        $doc = IdentityDocument::sole();
        $this->assertNull($doc->recognized_type);
        $this->assertSame('RG/CIN', $doc->typeLabel(), 'sem leitura, o tipo escolhido pela pessoa');
        // Sem a moldura informada, o documento é procurado dos dois lados do rosto.
        $this->captureSelfie($t, $this->selfiePhoto(), 'rg', [])->assertOk()->assertJson(['accepted' => true]);
        $this->assertSame('left', IdentityDocument::sole()->analysis['card']['source']);
        $this->assertSame(1, IdentityDocument::count(), 'a nova selfie substitui a anterior');
    }

    public function test_selfie_accepts_a_tilted_head_and_the_face_on_the_document_side(): void
    {
        $this->noOcr();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        $this->captureSelfie($t, $this->selfiePhoto(tilt: -34))->assertOk()->assertJson(['accepted' => true]);

        // Rosto e documento em lados trocados: o rosto na moldura do documento é o da pessoa, pelo tamanho.
        $swapped = ['face' => [0.03, 0.06, 0.36, 0.86], 'card' => [0.55, 0.3, 0.4, 0.4]];
        $this->captureSelfie($t, $this->selfiePhoto(), 'cnh', $swapped)->assertOk()->assertJson(['accepted' => true]);
        $this->assertSame('left', IdentityDocument::sole()->analysis['card']['source']);
        // E, sem o rosto da pessoa, a foto impressa no documento não conta como o rosto dela.
        $this->captureSelfie($t, $this->selfiePhoto(face: 0))->assertOk()->assertJson(['accepted' => false, 'reason' => 'no_face']);
    }

    /** @return list<array{string, bool}> */
    public static function scenes(): array
    {
        // [cena na moldura do documento, é um documento?]
        return [['card', true], ['green card', true], ['tilted card', true], ['bricks', false], ['two lines', false], ['foliage', false]];
    }

    #[DataProvider('scenes')]
    public function test_only_a_whole_card_counts_as_the_document(string $scene, bool $document): void
    {
        mt_srand(11);
        $im = imagecreatetruecolor(640, 450);
        imagefill($im, 0, 0, imagecolorallocate($im, 192, 196, 204));
        $c = fn (int $r, int $g, int $b) => imagecolorallocate($im, $r, $g, $b);
        if (str_contains($scene, 'card')) {
            // O RG verde claro, com letras fracas, sumia para o critério antigo, que pedia letras de alto contraste.
            [$paper, $ink] = $scene === 'green card' ? [$c(158, 186, 160), $c(132, 158, 136)] : [$c(214, 232, 214), $c(25, 30, 40)];
            $card = imagecreatetruecolor(210, 132);
            imagefill($card, 0, 0, $paper);
            for ($y = 16; $y < 116; $y += 14) {
                for ($x = 14; $x < 190; $x += mt_rand(10, 18)) {
                    imagefilledrectangle($card, $x, $y, $x + mt_rand(4, 8), $y + mt_rand(4, 7), $ink);
                }
            }
            $card = $scene === 'tilted card' ? imagerotate($card, 13, $c(192, 196, 204)) : $card;
            imagecopy($im, $card, 145 - intdiv(imagesx($card), 2), 256 - intdiv(imagesy($card), 2), 0, 0, imagesx($card), imagesy($card));
        } elseif ($scene === 'bricks') {
            for ($y = 0, $row = 0; $y < 450; $y += 60, $row++) {
                imagefilledrectangle($im, 0, $y, 330, $y + 3, $c(120, 110, 105));
                for ($x = $row % 2 ? 0 : 60; $x < 330; $x += 120) {
                    imagefilledrectangle($im, $x, $y, $x + 3, $y + 60, $c(120, 110, 105));
                }
            }
        } elseif ($scene === 'two lines') {
            // Batente de porta e rodapé: duas bordas retas com textura, que o critério antigo aceitava.
            imagefilledrectangle($im, 0, 330, 330, 449, $c(120, 90, 70));
            imagefilledrectangle($im, 0, 0, 60, 449, $c(120, 90, 70));
        } else {
            for ($i = 0; $i < 900; $i++) {
                imagefilledellipse($im, mt_rand(0, 320), mt_rand(0, 449), mt_rand(5, 26), mt_rand(5, 26), $c(mt_rand(20, 110), mt_rand(70, 170), mt_rand(20, 80)));
            }
        }
        $found = app(CardFinder::class)->find($im, ['x' => 40, 'y' => 190, 'w' => 210, 'h' => 132]);
        $this->assertSame($document, $found && $found['score'] >= IdDocumentService::CARD_MIN_SCORE, json_encode($found));
    }

    public function test_the_person_is_told_what_was_not_identified_and_to_try_again(): void
    {
        $this->noOcr();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        foreach ([
            'no_face' => [$this->selfiePhoto(face: 0), 'Não identificamos seu rosto: a foto não ficou boa.'],
            'no_document' => [$this->selfiePhoto(card: false), 'Não identificamos o documento: a foto não ficou boa.'],
            'no_face_no_document' => [$this->selfiePhoto(face: 0, card: false), 'Não identificamos seu rosto nem o documento: a foto não ficou boa.'],
        ] as $reason => [$photo, $start]) {
            $message = $this->captureSelfie($t, $photo)->assertOk()->assertJson(['accepted' => false, 'reason' => $reason])->json('message');
            $this->assertStringStartsWith($start, $message);
            $this->assertStringEndsWith('tente de novo.', $message);
        }
        // Mesmo com o limite mais tolerante depois de duas recusas, a foto sem documento continua voltando.
        foreach (range(1, 3) as $i) {
            $this->captureSelfie($t, $this->selfiePhoto(card: false))->assertOk()->assertJson(['accepted' => false, 'reason' => 'no_document']);
        }
        $this->assertSame(0, IdentityDocument::count());
        $this->captureSelfie($t, $this->selfiePhoto())->assertOk()->assertJson(['accepted' => true]);
    }

    public function test_selfie_capture_is_only_for_the_selfie_signer_while_signing_and_tolerates_malformed_guides(): void
    {
        $this->fakeOcr();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [
            $this->signer(['auth_method' => 'selfie', 'require_tax_id' => false]),
            $this->signer(['name' => 'Bia Documento', 'email' => 'bia@teste.test', 'auth_method' => 'document', 'require_tax_id' => false]),
            $this->signer(['name' => 'Caio Link', 'email' => 'caio@teste.test', 'auth_method' => 'link', 'require_tax_id' => false]),
        ])->assertSessionHasNoErrors();
        [$maria, $bia, $caio] = $env->recipients()->orderBy('id')->get()->all();
        [$tm, $tb, $tc] = [$maria->issueToken(), $bia->issueToken(), $caio->issueToken()];
        auth()->logout();
        foreach ([$tm, $tb, $tc] as $t) {
            $this->post(route('signing.consent', $t));
        }

        // Documento pessoal: só frente e verso; link pessoal: não guarda fotos (a rota nem existe para ele).
        $this->post(route('signing.identity.store', $tb), ['side' => 'selfie', 'document_type' => 'cnh', 'image' => $this->selfiePhoto()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('side');
        $this->captureSelfie($tc, $this->selfiePhoto())->assertNotFound();
        $this->assertSame(0, IdentityDocument::count());

        // Moldura do documento sem sentido e meta que não é JSON: ignoradas (o servidor procura dos dois lados do rosto).
        $this->captureSelfie($tm, $this->selfiePhoto(), 'cnh', ['card' => 'x', 'face' => [1]])->assertOk()->assertJson(['accepted' => true]);
        $this->assertNotSame('guide', IdentityDocument::sole()->analysis['card']['source']);
        $this->post(route('signing.identity.store', $tm), ['side' => 'selfie', 'document_type' => 'cnh', 'image' => $this->selfiePhoto(), 'meta' => '{quebrado'], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['accepted' => true]);
        $this->assertSame(1, IdentityDocument::where('recipient_id', $maria->id)->count(), 'a nova selfie substitui a anterior');

        // Depois de assinar, a selfie não muda mais.
        $this->post(route('signing.finish', $tm))->assertSessionHasNoErrors();
        $this->assertSame('signed', $maria->fresh()->status);
        $sha = IdentityDocument::sole()->sha256;
        $this->captureSelfie($tm, $this->selfiePhoto())->assertStatus(422)->assertJsonValidationErrors('envelope');
        $this->assertSame($sha, IdentityDocument::sole()->sha256);
    }

    public function test_selfie_attempts_are_limited_per_signer(): void
    {
        $this->noOcr();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));

        for ($i = 0; $i < IdDocumentService::MAX_ATTEMPTS; $i++) {
            RateLimiter::hit("identity-capture:{$r->id}", 3600);
        }
        $this->captureSelfie($t, $this->selfiePhoto())->assertOk()->assertJson(['accepted' => false, 'reason' => 'rate_limit'])
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Muitas tentativas seguidas.'));
        $this->assertSame(0, IdentityDocument::count(), 'nada guardado além do limite');
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'identity_document_captured')->count());
    }

    public function test_switching_between_document_and_selfie_in_a_correction_discards_the_photos(): void
    {
        $this->noOcr();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasNoErrors();
        $r = $env->recipients()->first();
        $t = $r->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $this->captureSelfie($t, $this->selfiePhoto())->assertOk()->assertJson(['accepted' => true]);
        $path = IdentityDocument::sole()->path;

        $this->actingAs($sender);
        $env->update(['status' => 'correct']);
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'auth_method' => 'selfie', 'require_tax_id' => false])]])->assertSessionHasNoErrors();
        $this->assertSame(1, IdentityDocument::count(), 'mesma pessoa e mesma forma: a selfie continua');
        $this->put(route('envelopes.update', $env), ['recipients' => [$this->signer(['id' => $r->id, 'auth_method' => 'document', 'require_tax_id' => false])]])->assertSessionHasNoErrors();
        $this->assertSame(0, IdentityDocument::count(), 'trocar a selfie pelo documento pessoal descarta a foto');
        $this->assertFalse(app(DocumentStorage::class)->exists($path), 'e o arquivo');
    }

    public function test_selfie_is_unavailable_when_the_feature_is_off(): void
    {
        Feature::updateOrCreate(['key' => 'auth_selfie'], ['name' => 'Autenticação por selfie com documento', 'area' => 'app', 'default_enabled' => false]);
        app(FeatureManager::class)->flush();
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.selfie.available', false)->where('authMethods.selfie.reason', 'não está liberada para a sua conta.'));
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie'])])->assertSessionHasErrors('envelope');
        $this->assertStringContainsString('A autenticação por selfie com documento está indisponível', session('errors')->get('envelope')[0]);
    }

    public function test_selfie_follows_the_plan_with_the_cheapest_plan_that_has_it_and_the_account_can_switch_it_off(): void
    {
        $plans = $this->testPlans();
        $sender = User::factory()->create();
        $sender->account->update(['plan_id' => $plans['Team']->id]);
        $env = $this->draft($sender->fresh());
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.selfie.available', true)->where('authMethods.selfie.reason', null));

        // Fora do plano (30/11/2026, como no gratuito): cadeado com o plano mais barato que tem, e o envio barrado.
        FeatureOverride::create(['feature_key' => 'auth_selfie', 'scope' => 'plan', 'scope_id' => $plans['Team']->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.selfie.available', false)
            ->where('authMethods.selfie.reason', 'faz parte do plano Business.')->where('locked.auth_selfie', 'Business'));
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie'])])->assertSessionHasErrors('envelope');
        FeatureOverride::where(['feature_key' => 'auth_selfie', 'scope' => 'plan'])->delete();
        app(FeatureManager::class)->flush();

        // Caso especial da conta (Superadmin): desliga, com o motivo que não manda trocar de plano, e barra o envio.
        FeatureOverride::create(['feature_key' => 'auth_selfie', 'scope' => 'account', 'scope_id' => $sender->account_id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('authMethods.selfie.available', false)->where('authMethods.selfie.reason', 'não está liberada para a sua conta.'));
        $this->sendFromPrepare($env, [$this->signer(['auth_method' => 'selfie', 'require_tax_id' => false])])->assertSessionHasErrors('envelope');
        $this->assertStringContainsString('A autenticação por selfie com documento está indisponível: não está liberada para a sua conta. Escolha outra forma de autenticação.', session('errors')->get('envelope')[0]);
        $this->assertSame('created', $env->fresh()->status);

        // A mesma regra no GET /api/v1/account (aplicativos conectados), com o motivo de verdade.
        [, $token] = ApiToken::issue($sender->fresh(), 'teste');
        $this->getJson('/api/v1/account', ['Authorization' => "Bearer {$token}"])->assertOk()
            ->assertJsonPath('data.capabilities.auth_methods', fn ($methods) => collect($methods)->firstWhere('key', 'selfie')['available'] === false
                && collect($methods)->firstWhere('key', 'selfie')['reason'] === 'Não está liberada para a sua conta.');
    }
}
