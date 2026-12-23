<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\User;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ComparesPdfPages;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * "Documento original" e o "SHA-256 original" (22/12/2026): o número impresso na trilha, na tela e na API é o do arquivo que
 * qualquer parte baixa, com um ou com vários documentos.
 */
class OriginalDocumentTest extends TestCase
{
    use ComparesPdfPages, SendsEnvelopes;

    protected function sentWith(User $sender, int $documents): Envelope
    {
        $env = $this->draft($sender, $documents);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')])->assertSessionHasNoErrors();

        return $env->fresh();
    }

    protected function complete(Envelope $env): Envelope
    {
        $this->signAs($this->tokenFrom($this->mailsTo('ana@teste.test')->last()));
        $env->refresh();
        $this->assertSame('completed', $env->status);

        return $env;
    }

    /** @return array<string, string> caminho => bytes do Documento original por cada um dos canais */
    protected function originals(Envelope $env, User $sender): array
    {
        $out = [];
        foreach (['tela', 'tela de novo'] as $path) {
            $out[$path] = $this->actingAs($sender)->get(route('envelopes.download', [$env, 'original']))->assertOk()->getContent();
        }
        $file = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($file, $this->get(route('envelopes.download', [$env, 'package']))->assertOk()->getContent());
        $zip = new \ZipArchive;
        $zip->open($file);
        $out['pacote'] = (string) $zip->getFromName('contrato-de-teste-original.pdf');
        $this->assertStringContainsString("SHA-256: {$env->original_sha256}\r\n(é o mesmo \"SHA-256 original\" impresso na trilha de assinaturas)", (string) $zip->getFromName('LEIA-ME.txt'));
        $zip->close();
        unlink($file);
        auth()->logout();
        $out['link de quem assina'] = $this->get(route('signing.download', [$env->recipients()->first()->issueToken(), 'original']))->assertOk()->getContent();
        [, $api] = ApiToken::issue($sender, 'teste');
        $out['API'] = $this->withToken($api)->get("/api/v1/envelopes/{$env->id}/documents/original")->assertOk()->getContent();
        app('auth')->forgetGuards();
        [, $device] = ApiToken::issue($sender, 'App', 'device');
        $out['app'] = $this->withToken($device)->get("/api/app/envelopes/{$env->id}/files/original")->assertOk()->getContent();
        app('auth')->forgetGuards();
        $this->flushHeaders();

        return $out;
    }

    #[DataProvider('documents')]
    public function test_the_printed_number_is_the_one_of_the_file_anyone_downloads(int $documents): void
    {
        $this->requireGhostscript();
        $sender = User::factory()->create();
        $env = $this->complete($this->sentWith($sender, $documents));

        foreach ($this->originals($env, $sender) as $path => $bytes) {
            $this->assertSame($env->original_sha256, hash('sha256', $bytes), $path);
        }
        $printed = str_replace(' ', '', $this->words(app(DocumentStorage::class)->get($env->final_document_path)));
        $this->assertStringContainsString("SHA-256original{$env->original_sha256}", $printed);
    }

    /** @return array<string, array{0: int}> */
    public static function documents(): array
    {
        return ['um documento' => [1], 'dois documentos' => [2], 'dez documentos' => [10]];
    }

    /** Sem o qpdf (hospedagem compartilhada), cada junção sai diferente: por isso o arquivo do envio é guardado. */
    public function test_without_qpdf_the_file_is_still_always_the_same(): void
    {
        config(['services.qpdf.binary' => '/nao/existe/qpdf']);
        $sender = User::factory()->create();
        $env = $this->complete($this->sentWith($sender, 2));
        $this->travel(1)->hours();
        foreach ($this->originals($env, $sender) as $path => $bytes) {
            $this->assertSame($env->original_sha256, hash('sha256', $bytes), $path);
        }
    }

    public function test_the_number_only_changes_when_the_correction_changes_the_documents(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentWith($sender, 2);
        $first = $env->original_sha256;

        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env))->assertSessionHasNoErrors();
        $this->assertSame($first, $env->fresh()->original_sha256, 'os mesmos documentos');

        $this->post(route('envelopes.correct', $env));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('aditivo.pdf')]])->assertOk();
        $during = $this->get(route('envelopes.download', [$env, 'original']))->assertOk()->getContent();
        $this->assertNotSame($first, hash('sha256', $during), 'durante a correção, os documentos de agora');
        $this->sendFromScreen($env, $this->screenPayload($env))->assertSessionHasNoErrors();
        $env = $this->complete($env->fresh());
        $this->assertNotSame($first, $env->original_sha256);
        foreach ($this->originals($env, $sender) as $path => $bytes) {
            $this->assertSame($env->original_sha256, hash('sha256', $bytes), $path);
        }
    }

    /** O documento retirado na correção sai mesmo: também o arquivo que juntava todos, do envio anterior. */
    public function test_a_document_removed_in_the_correction_leaves_no_copy(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentWith($sender, 2);
        $joined = fn () => array_values(array_filter(Storage::disk('local')->files("envelopes/{$env->account_id}/{$env->id}"), fn (string $path) => str_starts_with(basename($path), 'original-')));
        $this->assertCount(1, $before = $joined());

        $this->post(route('envelopes.correct', $env));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('aditivo.pdf')]])->assertOk();
        $this->sendFromScreen($env, $this->screenPayload($env))->assertSessionHasNoErrors();
        $this->assertCount(1, $now = $joined());
        $this->assertNotSame($before, $now);

        $this->post(route('envelopes.correct', $env));
        foreach ($env->documents()->orderBy('id')->skip(1)->take(5)->get() as $document) {
            $this->delete(route('documents.destroy', [$env, $document]))->assertSessionHasNoErrors();
        }
        $this->sendFromScreen($env, $this->screenPayload($env))->assertSessionHasNoErrors();
        $this->assertSame([], $joined(), 'com um documento só, o original é ele mesmo');
        $this->get(route('envelopes.download', [$env, 'original']))->assertOk();
    }

    /** O mesmo sem reenviar: a correção parada ou o envelope anulado também não guardam o documento retirado. */
    public function test_a_removed_document_leaves_no_copy_when_the_correction_is_not_sent(): void
    {
        $sender = User::factory()->create();
        $env = $this->sentWith($sender, 2);
        $joined = fn () => array_values(array_filter(Storage::disk('local')->files("envelopes/{$env->account_id}/{$env->id}"), fn (string $path) => str_starts_with(basename($path), 'original-')));
        $this->post(route('envelopes.correct', $env));
        $this->assertCount(1, $joined(), 'sem mudar nada, ainda dá para desistir da correção');
        $this->delete(route('documents.destroy', [$env, $env->documents()->orderByDesc('id')->firstOrFail()]))->assertSessionHasNoErrors();
        $this->assertSame([], $joined());
        $this->post(route('envelopes.void', $env), ['reason' => 'Documento errado'])->assertSessionHasNoErrors();
        $this->get(route('envelopes.download', [$env, 'original']))->assertOk();
    }

    /** Enviado antes da mudança e ainda em curso: o número da trilha sai certo na conclusão. */
    #[DataProvider('documents')]
    public function test_an_envelope_sent_before_gets_the_right_number_when_it_is_completed(int $documents): void
    {
        $sender = User::factory()->create();
        $env = $this->sentWith($sender, $documents);
        $this->sentBefore($env);
        $env = $this->complete($env);
        foreach ($this->originals($env, $sender) as $path => $bytes) {
            $this->assertSame($env->original_sha256, hash('sha256', $bytes), $path);
        }
    }

    /** Concluído antes: o número impresso no documento assinado não muda, e o LEIA-ME diz que ele não é o do arquivo. */
    public function test_an_envelope_completed_before_stays_as_it_is(): void
    {
        $sender = User::factory()->create();
        $env = $this->complete($this->sentWith($sender, 2));
        $old = $this->sentBefore($env);
        $final = $env->final_sha256;

        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'original']))->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($file, $this->get(route('envelopes.download', [$env, 'package']))->assertOk()->getContent());
        $zip = new \ZipArchive;
        $zip->open($file);
        $sha = hash('sha256', (string) $zip->getFromName('contrato-de-teste-original.pdf'));
        $readme = (string) $zip->getFromName('LEIA-ME.txt');
        $zip->close();
        unlink($file);
        $this->assertStringContainsString("SHA-256: {$sha}\r\n(o \"SHA-256 original\" impresso na trilha deste envelope é o da montagem usada no envio", $readme);
        $this->assertSame([$old, $final], [$env->fresh()->original_sha256, $env->fresh()->final_sha256]);
    }

    /** Como os envelopes de antes: o número de um arquivo que ninguém guardou. */
    protected function sentBefore(Envelope $env): string
    {
        $disk = Storage::disk('local');
        $disk->delete(array_filter($disk->allFiles("envelopes/{$env->account_id}/{$env->id}"), fn ($path) => str_contains($path, '/original-')));
        $env->forceFill(['original_sha256' => $old = hash('sha256', 'junção descartada')])->save();

        return $old;
    }
}
