<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Pdf\PdfService;
use App\Services\SigningService;
use App\Services\Storage\DocumentStorage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use setasign\Fpdi\Tcpdf\Fpdi;
use Tests\TestCase;

/**
 * Trilha de um envelope de teste parecido com o do modelo da identidade visual
 * (docs/identidade-visual/11-assinatura-e-evidencias/modelo-pdf): SMS, documento pessoal fotografado e assinatura
 * desenhada, com dados fictícios, um campo de assinatura e rubricas em todas as páginas (para o carimbo nas páginas do
 * documento). Confere a estrutura (layout minimalista em Arial, tudo em sequência) e os links da trilha no documento
 * assinado e, com TRAIL_SAMPLE_OUT=<pasta>, grava trilha.pdf, trilha-icp.pdf, documento-assinado.pdf e comprovante.pdf
 * para comparar com o modelo.
 */
class TrailSampleTest extends TestCase
{
    public function test_sample_trail_follows_the_visual_identity_model(): void
    {
        [$env, $completedAt, $icp] = $this->sample();
        $pdf = app(PdfService::class);
        $trail = $pdf->trail($env, $completedAt);
        $withIcp = $pdf->trail($env, $completedAt, $icp);
        $final = $pdf->renderFinal($env->fresh(), $completedAt, $icp);
        // Tudo em sequência, sem quebra de página forçada (02/12/2026): 2 páginas; conforme o ID aleatório do envelope
        // quebra a linha, os anexos passam inteiros para uma terceira.
        $this->assertContains($this->pages($trail), [2, 3], 'documento, assinaturas, histórico, validade e anexos em sequência');
        $this->assertSame($env->documents->sum('pages') + $this->pages($withIcp), $this->pages($final), 'documento + trilha');

        // Links da trilha: o FPDI copia as anotações de URI das páginas do DomPDF para o documento assinado; o carimbo das
        // páginas do documento também leva o link da verificação.
        foreach ([Notifier::url('verify.show'), 'https://validar.iti.gov.br', 'https://'.config('site.domain').'/termos-de-uso'] as $url) {
            // A TCPDF grava as anotações sem compressão: a ação de URI aparece em texto no PDF.
            $this->assertStringContainsString('/URI ('.$url.')', $final, "link {$url} no documento assinado");
        }

        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $completedAt, 'icp' => $icp])->render();
        foreach (['Concluído</b> em 10/11/2026 11:03:02 · 3 de 3 assinaturas', 'Histórico', 'Validade jurídica', 'Anexos de autenticação',
            'Código de 6 dígitos enviado por SMS', 'Documento pessoal (tipo informado: CNH)', 'Assinatura desenhada na tela', 'Chrome 130 · Windows', 'Safari 18 · iOS 18', 'alt="ICP-Brasil"'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // O papel de quem assina, em negrito, na linha da data, no histórico e nas fotos do documento e da selfie; sem papel, só "Assinou em".
        foreach (['Documento pessoal e selfie · Renata Okada <span>· assinou como <b>Vendedor </b>· fotografado pela câmera do navegador em 10/11/2026 10:46:20</span>',
            'Selfie · tipo informado: CNH · tirada pela câmera do navegador em 10/11/2026 10:47:02 · SHA-256 ',
            'Assinatura desenhada · Carlos Eduardo Lima <span>· desenhada na tela em 10/11/2026 11:02:55</span>',
            '<span class="k">Assinou em</span> 10/11/2026 09:40:41', '<span class="k">Assinou como <b>Vendedor </b>em</span> 10/11/2026 10:48:12',
            '<span class="k">Assinou como <b>Testemunha e fiador </b>em</span> 10/11/2026 11:02:55', '<b>Thiago Mendes </b>assinou o envelope.',
            '<b>Renata Okada </b>assinou como <b>vendedor </b>o envelope (documento pessoal).', '<b>Carlos Eduardo Lima </b>assinou como <b>testemunha e fiador </b>o envelope (assinatura na tela).'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // As etapas de cada assinatura vão embaixo dela, com o horário; o IP só quando é outro. O comprovante traz tudo, uma por linha.
        $this->assertStringContainsString('<div class="st">Aceite do termo 09:31:40 · Código enviado por SMS 09:40:12 · Código confirmado 09:40:33</div>', $html);
        $this->assertStringContainsString('<div class="st">Aceite do termo 10:22:05 (IP 203.0.113.99) · Frente do documento 10:46:20 · Verso do documento 10:46:37 · Selfie 10:47:02</div>', $html);
        $this->assertStringContainsString('<span>20 eventos</span>', $html);
        $this->assertStringNotContainsString('aceitou o termo', $html);
        $full = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'certificate', 'completedAt' => $completedAt])->render();
        $this->assertSame([3, 0], [substr_count($full, 'aceitou o termo'), substr_count($full, 'class="st"')]);

        if ($out = getenv('TRAIL_SAMPLE_OUT')) {
            file_put_contents("{$out}/trilha.pdf", $trail);
            file_put_contents("{$out}/trilha-icp.pdf", $withIcp);
            file_put_contents("{$out}/documento-assinado.pdf", $final);
            $env->forceFill(['status' => 'completed', 'completed_at' => $completedAt, 'final_sha256' => hash('sha256', $final)])->save();
            file_put_contents("{$out}/comprovante.pdf", $pdf->certificate($env->fresh()));
        }
    }

    protected function pages(string $pdf): int
    {
        $file = tempnam(sys_get_temp_dir(), 'tsp');
        file_put_contents($file, $pdf);
        try {
            return (new Fpdi)->setSourceFile($file);
        } finally {
            @unlink($file);
        }
    }

    /** @return array{0: Envelope, 1: Carbon, 2: array<string, mixed>} */
    protected function sample(): array
    {
        $tz = 'America/Sao_Paulo';
        $at = fn (string $hms) => Carbon::parse("2026-11-10 {$hms}", $tz)->utc();
        $account = Account::factory()->create(['name' => 'Horizonte Engenharia Ltda.']);
        $sender = User::factory()->create(['account_id' => $account->id, 'name' => 'Mariana Albuquerque', 'email' => 'mariana.albuquerque@example.com', 'timezone' => $tz]);
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('Contrato de prestação de serviços — Reforma da sede.pdf')]])->assertOk();
        $doc = $env->documents()->first();
        $env->forceFill([
            'subject' => $doc->name, 'status' => 'sent', 'envelope_id_stamping' => true,
            'original_sha256' => hash('sha256', app(DocumentStorage::class)->get($doc->pdf_path)), 'created_at' => $at('09:12:30'),
        ])->save();
        auth()->logout();
        // O registro de criação feito pela rota acima sai: o histórico do exemplo é montado abaixo, com as datas do modelo.
        AuditEvent::where('envelope_id', $env->id)->delete();

        $storage = app(DocumentStorage::class);
        $people = [
            ['name' => 'Thiago Mendes', 'role_name' => 'Contratante', 'email' => 'thiago.mendes@example.com', 'phone' => '5511987654821', 'channel' => 'email', 'auth_method' => 'sms', 'signed_at' => '09:40:41', 'ip' => '198.51.100.24', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36', 'hash' => '4C2E9A71B05D'],
            ['name' => 'Renata Okada', 'role_name' => null, 'sign_as' => ['seller'], 'email' => 'renata.okada@example.com', 'phone' => '5541988880158', 'channel' => 'whatsapp', 'auth_method' => 'document', 'signed_at' => '10:48:12', 'ip' => '203.0.113.58', 'ua' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'hash' => '9F9F7FE6F0E4'],
            ['name' => 'Carlos Eduardo Lima', 'role_name' => null, 'sign_as' => ['witness', 'surety'], 'email' => null, 'phone' => '5541999991377', 'channel' => 'sms', 'auth_method' => 'signature', 'signed_at' => '11:02:55', 'ip' => '198.51.100.131', 'ua' => 'Mozilla/5.0 (Linux; Android 15; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36', 'hash' => '1D7B3F08C6A2'],
        ];
        $recipients = [];
        foreach ($people as $i => $p) {
            $recipients[$i] = Recipient::create([
                'envelope_id' => $env->id, 'type' => 'signer', 'name' => $p['name'], 'role_name' => $p['role_name'], 'sign_as' => $p['sign_as'] ?? null, 'email' => $p['email'], 'phone' => $p['phone'],
                'channel' => $p['channel'], 'auth_method' => $p['auth_method'], 'routing_order' => 1, 'status' => 'signed', 'require_tax_id' => false,
                'signed_at' => $at($p['signed_at']), 'signed_ip' => $p['ip'], 'signed_user_agent' => $p['ua'], 'signature_hash' => $p['hash'],
            ]);
        }
        $carlos = $recipients[2];
        $carlos->forceFill(['signature_type' => 'draw', 'signature_path' => $storage->put("signatures/{$env->id}-carlos.png", $this->signaturePng())])->save();
        foreach (['front' => '10:46:20', 'back' => '10:46:37', 'selfie' => '10:47:02'] as $side => $hms) {
            $jpeg = $this->cardJpeg($side);
            IdentityDocument::create([
                'envelope_id' => $env->id, 'recipient_id' => $recipients[1]->id, 'side' => $side, 'document_type' => 'cnh', 'recognized_type' => null,
                'path' => $storage->put("identity/{$env->id}-{$side}.bin", Crypt::encryptString($jpeg)), 'sha256' => hash('sha256', $jpeg),
                'width' => 900, 'height' => 570, 'bytes' => strlen($jpeg), 'analysis' => [], 'ip' => '203.0.113.58', 'created_at' => $at($hms), 'updated_at' => $at($hms),
            ]);
        }

        $event = function (string $hms, string $action, string $description, ?Recipient $r = null, bool $fromSender = false, ?string $ip = null) use ($env, $sender, $at) {
            AuditEvent::create([
                'envelope_id' => $env->id, 'recipient_id' => $r?->id, 'user_id' => $fromSender ? $sender->id : null, 'action' => $action, 'description' => $description,
                'actor_name' => $fromSender ? $sender->name : ($r?->name ?? 'Sistema'), 'actor_email' => $fromSender ? $sender->email : $r?->email,
                'source' => 'web', 'ip' => $ip ?? ($fromSender ? '203.0.113.10' : ($r ? $r->signed_ip : null)), 'envelope_status' => 'sent', 'created_at' => $at($hms),
            ]);
        };
        [$thiago, $renata] = $recipients;
        $docs = $doc->name;
        $event('09:12:30', 'created', "O envelope foi criado por {$sender->name}", null, true);
        $event('09:14:02', 'sent', 'O envelope foi enviado', null, true);
        foreach ([[$thiago, '09:14:03'], [$renata, '09:14:03'], [$carlos, '09:14:04']] as [$r, $hms]) {
            $event($hms, 'sent', "Convite enviado a {$r->name} [{$r->contactLabel()}]", $r, true);
        }
        $event('09:31:15', 'opened', "{$thiago->name} abriu o envelope [documentos: {$docs}]", $thiago);
        $event('09:31:40', 'consented', "{$thiago->name} aceitou o termo de uso de assinatura eletrônica", $thiago);
        $event('09:40:12', 'sms_code_sent', 'Código de assinatura enviado '.SigningService::tokenVia('sms')." a {$thiago->name} [".$thiago->tokenDestinationMasked().']', $thiago);
        $event('09:40:33', 'signature_token_verified', "Assinatura de {$thiago->name} confirmada com o código enviado ".SigningService::tokenVia('sms').' ['.$thiago->tokenDestinationMasked().']', $thiago);
        $event('09:40:41', 'signed', "{$thiago->name} assinou o envelope", $thiago);
        $event('10:21:50', 'opened', "{$renata->name} abriu o envelope [documentos: {$docs}]", $renata);
        $event('10:22:05', 'consented', "{$renata->name} aceitou o termo de uso de assinatura eletrônica", $renata, ip: '203.0.113.99');
        $event('10:46:20', 'identity_document_captured', 'Frente do documento pessoal fotografada pela câmera do navegador (tipo informado: CNH)', $renata);
        $event('10:46:37', 'identity_document_captured', 'Verso do documento pessoal fotografado pela câmera do navegador (tipo informado: CNH)', $renata);
        $event('10:47:02', 'identity_document_captured', 'Selfie de Renata Okada com o documento pessoal tirada pela câmera do navegador', $renata);
        $event('10:48:12', 'signed', "{$renata->name} {$renata->signedSentence()} (documento pessoal)", $renata);
        $event('10:55:04', 'opened', "{$carlos->name} abriu o envelope [documentos: {$docs}]", $carlos);
        $event('10:55:30', 'consented', "{$carlos->name} aceitou o termo de uso de assinatura eletrônica", $carlos);
        $event('11:02:55', 'signed', "{$carlos->name} {$carlos->signedSentence()} (assinatura na tela)", $carlos);

        // Campo de assinatura na página 1 e rubricas em todas as páginas: o carimbo do envelope, a assinatura com o ID e as
        // rubricas desenhados pela TCPDF nas páginas do documento.
        Field::create(['envelope_id' => $env->id, 'document_id' => $doc->id, 'recipient_id' => $carlos->id, 'type' => 'signature', 'page' => 1,
            'x' => 140, 'y' => 548, 'width' => 150, 'height' => 46, 'value' => 'signed', 'filled_at' => $carlos->signed_at]);
        foreach ([$thiago, $renata] as $r) {
            $r->forceFill(['initials' => true, 'initialed_at' => $r->signed_at->copy()->subMinute()])->save();
        }

        $icp = ['subject_name' => 'EMPRESA EXEMPLO LTDA', 'cnpj' => '11222333000181', 'issuer_name' => 'AC CONSULTI RFB', 'development' => false, 'brand' => true];

        return [$env->fresh(), $at('11:03:02'), $icp];
    }

    /** Assinatura de teste desenhada com o GD (traço contínuo em nanquim, fundo transparente). */
    protected function signaturePng(): string
    {
        $im = imagecreatetruecolor(640, 180);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $ink = imagecolorallocate($im, 14, 19, 47);
        imagesetthickness($im, 4);
        $prev = null;
        for ($i = 0; $i <= 520; $i++) {
            $x = 24 + $i * 1.1;
            $y = 100 + 46 * sin($i / 21) * (1 - $i / 700) + 26 * sin($i / 6.2) - ($i > 300 ? 18 * sin(($i - 300) / 30) : 0);
            if ($prev) {
                imageline($im, (int) $prev[0], (int) $prev[1], (int) $x, (int) $y, $ink);
            }
            $prev = [$x, $y];
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    /** Foto neutra de documento (ilustração, como no modelo): cartão com foto e linhas de texto em cinza. */
    protected function cardJpeg(string $side): string
    {
        $im = imagecreatetruecolor(900, 570);
        imagefill($im, 0, 0, imagecolorallocate($im, 214, 218, 228));
        $card = imagecolorallocate($im, 250, 250, 252);
        $line = imagecolorallocate($im, 180, 186, 200);
        imagefilledrectangle($im, 60, 50, 840, 520, $card);
        imagerectangle($im, 60, 50, 840, 520, $line);
        if ($side === 'front') {
            imagefilledrectangle($im, 100, 110, 330, 400, imagecolorallocate($im, 200, 205, 216));
            foreach ([140, 200, 260, 320, 380] as $k => $y) {
                imagefilledrectangle($im, 380, $y, 380 + [380, 300, 340, 260, 320][$k], $y + 22, $line);
            }
        } else {
            foreach ([110, 170, 230, 290, 350, 410] as $k => $y) {
                imagefilledrectangle($im, 100, $y, 100 + [640, 560, 600, 520, 640, 480][$k], $y + 22, $line);
            }
        }
        ob_start();
        imagejpeg($im, null, 85);

        return (string) ob_get_clean();
    }
}
