<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use App\Support\Downloads;
use Tests\TestCase;

/**
 * Nome sugerido do envelope (o do primeiro documento, sem a extensão) e nome do documento assinado (o do documento
 * original mais "-ODSign.pdf"), com os acentos no filename* do Content-Disposition.
 */
class DownloadNamesTest extends TestCase
{
    /** 1x1 PNG transparente */
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function test_envelope_name_is_the_first_document_without_extension(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();

        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('Contrato de Locação: Ana.pdf')]])
            ->assertOk()->assertJsonPath('subject', 'Contrato de Locação: Ana');
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('Anexo I.pdf')]])
            ->assertOk()->assertJsonPath('subject', 'Contrato de Locação: Ana');
        $this->assertSame('Contrato de Locação: Ana', $env->fresh()->subject, 'o segundo documento não troca o nome');

        // Nome já escolhido fica; nos modelos, nada é sugerido.
        $this->post(route('envelopes.store'));
        $named = Envelope::query()->whereKeyNot($env->id)->latest('created_at')->latest('id')->first();
        $named->update(['subject' => 'Locação do apartamento 12']);
        $this->postJson(route('documents.store', $named), ['files' => [$this->fixturePdf('contrato.pdf')]])->assertOk();
        $this->assertSame('Locação do apartamento 12', $named->fresh()->subject);
        $named->update(['subject' => null, 'is_template' => true]);
        $this->postJson(route('documents.store', $named), ['files' => [$this->fixturePdf('modelo.pdf')]])->assertOk();
        $this->assertNull($named->fresh()->subject);
    }

    public function test_signed_document_is_named_after_the_original_document(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('Contrato de Locação: Ana.pdf'), $this->fixturePdf('Anexo I.pdf')]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Locação do apartamento 12',
            'recipients' => [['type' => 'signer', 'name' => 'Maria Teste', 'email' => 'maria@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'signature']],
            'send' => true,
        ])->assertSessionHasNoErrors();
        $t = $env->recipients()->first()->issueToken();
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Maria Teste', 'initials' => 'MT', 'signature' => self::PNG])->assertOk();
        $this->post(route('signing.finish', $t));
        $this->assertSame('completed', $env->fresh()->status);

        // O nome do primeiro documento (não o do envelope), sem os dois-pontos, com o acento no filename*.
        $disposition = 'attachment; filename="Contrato de Locacao Ana-ODSign.pdf"; filename*=UTF-8\'\'Contrato%20de%20Loca%C3%A7%C3%A3o%20Ana-ODSign.pdf';
        $this->get(route('signing.download', [$t, 'signed']))->assertOk()->assertHeader('content-disposition', $disposition);
        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'signed']))->assertOk()->assertHeader('content-disposition', $disposition);
        $this->get(route('envelopes.download', [$env, 'original']))->assertOk()->assertHeader('content-disposition', 'attachment; filename="locacao-do-apartamento-12-original.pdf"');
        $this->get(route('envelopes.download', [$env, 'certificate']))->assertOk()->assertHeader('content-disposition', 'attachment; filename="locacao-do-apartamento-12-comprovante.pdf"');

        $zip = $this->get(route('envelopes.download', [$env, 'package']))->assertOk()->assertHeader('content-disposition', 'attachment; filename="locacao-do-apartamento-12-trilha-completa.zip"')->getContent();
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $zip);
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($path));
        $this->assertNotFalse($archive->locateName('Contrato de Locação Ana-ODSign.pdf'));
        $this->assertNotFalse($archive->locateName('locacao-do-apartamento-12-comprovante.pdf'), 'o mesmo nome do download sozinho');
        $this->assertStringContainsString("sha256sum './Contrato de Locação Ana-ODSign.pdf'", $archive->getFromName('LEIA-ME.txt'));
        $archive->close();
        @unlink($path);
    }

    public function test_content_disposition_keeps_the_header_safe(): void
    {
        $this->assertSame('attachment; filename="contrato-ODSign.pdf"', Downloads::disposition('contrato-ODSign.pdf'));
        $this->assertSame("inline; filename=\"100 certo.pdf\"; filename*=UTF-8''100%25%20certo.pdf", Downloads::disposition('100% certo.pdf', 'inline'));
        $this->assertSame('attachment; filename="a b Set-Cookie: x.pdf"', Downloads::disposition("a\"b\r\nSet-Cookie: x.pdf"));
        $this->assertSame('attachment; filename="arquivo"', Downloads::disposition(''));

        $this->assertSame('Contrato de Locação Ana final', Downloads::safeName(" Contrato de Locação: Ana \"final\"\t"));
        $this->assertSame('documento', Downloads::safeName('/:*?'));
        $this->assertSame(200, strlen(Downloads::safeName(str_repeat('á', 130))), 'até 200 bytes, sem cortar um caractere ao meio');
    }
}
