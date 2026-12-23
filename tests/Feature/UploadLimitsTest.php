<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\EnvelopeApiController;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Pdf\PdfService;
use App\Services\SendingCapabilities;
use App\Services\SignerAttachments;
use App\Support\ErrorPage;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Envio de arquivos: os limites são os mesmos no servidor, na API, nos apps e nas telas, e a recusa diz o motivo. */
class UploadLimitsTest extends TestCase
{
    /** O PHP, o WAF e o nginx deixam passar o que o contrato promete, e nada além do limite que ele informa. */
    public function test_the_server_settings_follow_the_limits_of_the_contract(): void
    {
        $bytes = SendingCapabilities::MAX_TOTAL_MB * 1024 * 1024;
        $php = parse_ini_file(base_path('docker/php/php.ini'));
        $compose = (string) file_get_contents(base_path('docker-compose.override.yml'));
        $waf = fn (string $key) => (int) (preg_match("/{$key}: \"(\\d+)\"/", $compose, $m) ? $m[1] : 0);

        $this->assertSame(SendingCapabilities::MAX_TOTAL_MB.'M', $php['post_max_size']);
        $this->assertSame(SendingCapabilities::MAX_TOTAL_MB.'M', $php['upload_max_filesize'], 'quem recusa o arquivo grande é o app, com a mensagem certa');
        $this->assertSame([$bytes, $bytes], [$waf('MODSEC_REQ_BODY_LIMIT'), $waf('MODSEC_REQ_BODY_NOFILES_LIMIT')]);
        foreach (['docker/nginx/odsign-app.conf', 'docker/waf/site.conf.template'] as $file) {
            $conf = (string) file_get_contents(base_path($file));
            $this->assertStringContainsString('client_max_body_size '.SendingCapabilities::MAX_TOTAL_MB.'m;', $conf);
            $this->assertStringContainsString("~^/api/ '".json_encode(['message' => ErrorPage::TOO_LARGE], JSON_UNESCAPED_UNICODE)."';", $conf, 'a mesma frase do app, em JSON');
        }

        // Valores de um pedido cheio: por pessoa, os 12 simples e as listas (autenticação, papéis e documentos pedidos).
        $perPerson = 12 + count(Recipient::AUTH_METHODS) + Recipient::MAX_SIGN_AS + 3 * SignerAttachments::MAX_REQUESTS;
        $full = 50 * $perPerson + 9 * EnvelopeApiController::MAX_FIELDS + 10;
        $this->assertGreaterThan($full, (int) $php['max_input_vars']);
        $this->assertSame((int) $php['max_input_vars'], $waf('MODSEC_ARGUMENTS_LIMIT'));
        $this->assertSame('disable', $php['opcache.jit'], 'com o JIT, o QR Code do comprovante falha e nenhum envelope conclui (npm run e2e usa este arquivo)');
    }

    public function test_the_api_and_the_apps_tell_the_limit_of_the_whole_request(): void
    {
        $user = User::factory()->create();
        foreach (['personal' => '/api/v1/account', 'device' => '/api/app/me'] as $kind => $url) {
            $this->app['auth']->forgetGuards();
            [, $token] = ApiToken::issue($user, 'Teste', $kind);
            $this->getJson($url, ['Authorization' => "Bearer {$token}"])->assertOk()
                ->assertJsonPath('data.capabilities.max_files', 10)->assertJsonPath('data.capabilities.max_file_mb', 25)->assertJsonPath('data.capabilities.max_total_mb', 30);
        }
    }

    public function test_a_request_above_the_limit_is_refused_with_the_reason(): void
    {
        $this->withServerVariables(['CONTENT_LENGTH' => 100 * 1024 * 1024]);

        $this->postJson('/api/v1/envelopes')->assertStatus(413)->assertJsonPath('message', ErrorPage::TOO_LARGE);
        $this->postJson('/api/app/envelopes')->assertStatus(413)->assertJsonPath('message', ErrorPage::TOO_LARGE);
        $this->post(route('envelopes.store'))->assertStatus(413)
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 413)->where('message', null));
    }

    /** Arquivo de verdade, com o tipo lido do conteúdo (o de UploadedFile::fake diz o tipo pelo nome). */
    private function upload(string $bytes, string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'odsign-up');
        file_put_contents($path, $bytes);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_a_refused_file_says_what_happened_in_every_channel(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('envelopes.store'))->assertRedirect();
        $draft = Envelope::sole();
        [, $api] = ApiToken::issue($user, 'ERP');
        [, $app] = ApiToken::issue($user, 'iPhone', 'device');
        $rest = ['subject' => 'Contrato', 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test']]];
        $files = [
            'O arquivo está vazio.' => fn () => $this->upload('', 'contrato.pdf'),
            'O arquivo está com defeito ou não é do formato que o nome diz.' => fn () => $this->upload("\x00\x01\x02\xff".str_repeat("\x00\xfe", 500), 'contrato.pdf'),
            'Formato não suportado. Use: pdf, ' => fn () => $this->upload('MZ', 'programa.exe'),
            'Arquivo acima de 25 MB.' => fn () => UploadedFile::fake()->create('contrato.pdf', 25 * 1024 + 1, 'application/pdf'),
        ];
        foreach ($files as $message => $file) {
            foreach (['tela' => [route('documents.store', $draft), null], 'API' => ['/api/v1/envelopes', $api], 'apps' => ['/api/app/envelopes', $app]] as $channel => [$url, $token]) {
                $this->app['auth']->forgetGuards();
                $res = $token ? $this->post($url, ['files' => [$file()]] + $rest, ['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"])
                    : $this->actingAs($user)->post($url, ['files' => [$file()]], ['Accept' => 'application/json']);
                $errors = $res->assertStatus(422)->json('errors');
                $this->assertSame(['files.0'], array_keys($errors), "{$channel}: {$message}");
                $this->assertCount(1, $errors['files.0'], 'um motivo só');
                $this->assertStringStartsWith($message, $errors['files.0'][0], $channel);
            }
        }
        $this->assertSame(1, Envelope::withoutGlobalScopes()->count());
        $this->assertSame(0, $draft->documents()->count());
    }

    /** O Início envia um arquivo por requisição: o primeiro que serve cria o envelope, e os demais entram nele. */
    public function test_the_home_page_uploads_one_file_at_a_time(): void
    {
        $this->actingAs(User::factory()->create());
        $post = fn (string $url, UploadedFile $file) => $this->post($url, ['files' => [$file]], ['Accept' => 'application/json']);

        $post(route('envelopes.store'), $this->upload('', 'vazio.pdf'))->assertStatus(422);
        $this->assertSame(0, Envelope::count(), 'o arquivo recusado não deixa rascunho');

        $res = $post(route('envelopes.store'), $this->fixturePdf('um.pdf'))->assertCreated()->assertJsonPath('error', null);
        $envelope = Envelope::sole();
        $res->assertJsonPath('id', $envelope->id)->assertJsonPath('url', route('envelopes.prepare', $envelope));
        $post(route('documents.store', $envelope), $this->upload(substr((string) file_get_contents(base_path('tests/Fixtures/contrato-teste.pdf')), 0, 700), 'dois.pdf'))
            ->assertStatus(422)->assertJsonPath('errors.files.0', PdfService::INCOMPLETE);
        $post(route('documents.store', $envelope), $this->fixturePdf('tres.pdf'))->assertOk();

        $this->assertSame(['um.pdf', 'tres.pdf'], $envelope->documents()->orderBy('order')->pluck('name')->all());
        $this->assertSame('um', $envelope->fresh()->subject);
    }

    public function test_a_file_that_fails_does_not_leave_the_next_ones_out(): void
    {
        $broken = fn (string $name) => $this->upload(substr((string) file_get_contents(base_path('tests/Fixtures/contrato-teste.pdf')), 0, 700), $name);
        $res = $this->actingAs(User::factory()->create())->post(route('envelopes.store'), ['files' => [$this->fixturePdf('um.pdf'), $broken('dois.pdf'), $this->fixturePdf('tres.pdf'), $broken('quatro.pdf')]]);

        $envelope = Envelope::sole();
        $res->assertRedirect(route('envelopes.prepare', $envelope));
        $this->assertSame(['um.pdf', 'tres.pdf'], $envelope->documents()->orderBy('order')->pluck('name')->all());
        $this->assertStringContainsString('dois.pdf: ', session('error'));
        $this->assertStringContainsString('quatro.pdf: ', session('error'));
    }

    /** Sem o buffer, cinco pessoas baixando um documento grande numa internet lenta prendiam todos os processos do PHP. */
    public function test_a_slow_download_does_not_hold_a_php_process(): void
    {
        $this->assertMatchesRegularExpression('/^\s*proxy_buffering on;/m', (string) file_get_contents(base_path('docker/waf/site.conf.template')));
    }
}
