<?php

namespace Tests\Feature;

use App\Http\Controllers\VerifyController;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Support\Trail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Página pública da verificação (docs/modulos/provas-do-envelope.md): o que ela diz do arquivo que não serve e as horas da trilha. */
class VerifyPageTest extends TestCase
{
    /** O que a pessoa lê quando envia o arquivo dado. */
    protected function refusal(?UploadedFile $file): string
    {
        $this->post(route('verify.check'), $file ? ['file' => $file] : [])->assertSessionHasErrors('file');

        return (string) session('errors')->first('file');
    }

    public function test_a_file_that_cannot_be_checked_says_what_to_do(): void
    {
        $limit = VerifyController::uploadLimit();
        $this->assertLessThanOrEqual(25 * 1024 * 1024, $limit, 'o limite prometido é o que o servidor recebe');
        $this->get(route('verify.show'))->assertInertia(fn ($p) => $p->where('uploadLimit', $limit));

        $size = 'Envie um PDF de até '.intdiv($limit, 1024 * 1024).' MB. Para conferir um maior, cole o hash SHA-256 dele no campo abaixo.';
        $this->assertSame($size, $this->refusal(UploadedFile::fake()->create('contrato.pdf', intdiv($limit, 1024) + 1, 'application/pdf')));
        $path = tempnam(sys_get_temp_dir(), 'odt');
        $this->assertSame($size, $this->refusal(new UploadedFile($path, 'contrato.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true)), 'barrado pelo limite do PHP');
        @unlink($path);

        $kind = 'Envie o PDF do documento assinado ou do comprovante. No pacote (.zip), eles estão dentro: abra o arquivo antes.';
        $this->assertSame($kind, $this->refusal(UploadedFile::fake()->createWithContent('pacote.zip', "PK\x05\x06".str_repeat("\0", 18))));
        $this->assertSame('Escolha o PDF do documento assinado ou do comprovante.', $this->refusal(null));
    }

    /** O "SHA-256 original" impresso na trilha confirma o envelope, sem assunto nem nomes, e não vale como o documento assinado. */
    public function test_the_hash_printed_in_the_trail_confirms_the_envelope(): void
    {
        $sender = User::factory()->create(['timezone' => 'America/Manaus']);
        $at = Carbon::parse('2026-09-19 21:05:09', 'UTC');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $sha = hash('sha256', $pdf);
        $env = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato sigiloso', 'status' => 'completed',
            'completed_at' => $at, 'original_sha256' => $sha, 'final_sha256' => hash('sha256', 'assinado')]);
        foreach ([['Ana', 'signer', 'signed'], ['Bruno', 'signer', 'completed'], ['Carla', 'viewer', 'completed']] as [$name, $type, $status]) {
            Recipient::create(['envelope_id' => $env->id, 'type' => $type, 'name' => $name, 'email' => strtolower($name).'@teste.test', 'channel' => 'email', 'auth_method' => 'link', 'routing_order' => 1, 'status' => $status, 'signed_at' => $at]);
        }

        $answer = ['valid' => false, 'match' => 'original', 'completed_on' => null, 'file' => false, 'envelope_id' => strtoupper($env->id), 'completed_at' => $at->toIso8601String(),
            'timezone' => ['name' => 'America/Manaus', 'label' => 'GMT −04:00 (America/Manaus)'], 'signatures' => 2, 'live' => ['timestamp' => null, 'seal' => null]];
        $result = fn ($response) => $response->assertOk()->assertDontSee('sigiloso')->assertDontSee('Bruno')->viewData('page')['props']['result'];
        $this->assertSame($answer, $result($this->get(route('verify.show', $sha))));
        $this->assertSame([...$answer, 'file' => true], $result($this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('contrato.pdf', $pdf)])));
    }

    /** O mesmo arquivo em mais de um envelope: o número não diz qual deles é, e a página só o reconhece. */
    public function test_the_same_original_in_many_envelopes_shows_none_of_them(): void
    {
        $sender = User::factory()->create();
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $sha = hash('sha256', $pdf);
        $make = fn (string $status, string $original, ?string $final) => Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato sigiloso', 'status' => $status,
            'completed_at' => $final ? now() : null, 'original_sha256' => $original, 'final_sha256' => $final]);
        // O mesmo arquivo em dois envelopes (envio em massa) e outro ainda em curso.
        $make('completed', $sha, hash('sha256', 'assinado 1'));
        $make('completed', $sha, hash('sha256', 'assinado 2'));
        $make('sent', $pending = hash('sha256', 'em curso'), null);

        $answer = ['valid' => false, 'match' => 'original', 'completed_on' => null, 'file' => false, 'live' => ['timestamp' => null, 'seal' => null]];
        $result = fn ($response) => $response->assertOk()->viewData('page')['props']['result'];
        $this->assertSame($answer, $result($this->get(route('verify.show', $sha))));
        $this->assertSame($answer, $result($this->get(route('verify.show', strtoupper($sha)))));
        $this->assertSame([...$answer, 'file' => true], $result($this->post(route('verify.check'), ['file' => UploadedFile::fake()->createWithContent('contrato.pdf', $pdf)])));

        $this->assertNull($result($this->get(route('verify.show', $pending)))['match'], 'só de envelope concluído');
        $this->assertNull($result($this->get(route('verify.show', hash('sha256', 'outro'))))['match']);
        $signed = $result($this->get(route('verify.show', hash('sha256', 'assinado 1'))));
        $this->assertSame([true, 'contract'], [$signed['valid'], $signed['match']]);
    }

    /** Quem compara a página com o PDF vê as mesmas horas, com o fuso escrito. */
    public function test_hours_are_the_ones_printed_in_the_trail(): void
    {
        $sender = User::factory()->create(['timezone' => 'America/Manaus']);
        $at = Carbon::parse('2026-09-19 21:05:09', 'UTC');
        $env = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato', 'status' => 'completed', 'completed_at' => $at, 'final_sha256' => $sha = hash('sha256', 'contrato final')]);
        Recipient::create(['envelope_id' => $env->id, 'type' => 'signer', 'name' => 'Ana', 'email' => 'ana@teste.test', 'channel' => 'email', 'auth_method' => 'link', 'routing_order' => 1, 'status' => 'signed', 'signed_at' => $at]);

        $result = $this->get(route('verify.show', $sha))->assertOk()->viewData('page')['props']['result'];
        $this->assertSame(['name' => 'America/Manaus', 'label' => 'GMT −04:00 (America/Manaus)'], $result['timezone']);
        $this->assertSame([$at->toIso8601String(), $at->toIso8601String()], [$result['completed_at'], $result['signers'][0]['signed_at']]);

        // A mesma hora e o mesmo fuso do cabeçalho da trilha.
        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->completed_at])->render();
        $this->assertStringContainsString(Trail::zoneLabel('America/Manaus', $at), $html);
        $this->assertStringContainsString('19/09/2026 17:05:09', $html);
    }
}
