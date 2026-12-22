<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\EnvelopeApiController;
use App\Models\ApiToken;
use App\Models\Recipient;
use App\Models\User;
use App\Services\SendingCapabilities;
use App\Services\SignerAttachments;
use App\Support\ErrorPage;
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
}
