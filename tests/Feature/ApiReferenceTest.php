<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\EnvelopeApiController;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Docs\OpenApiSpec;
use App\Services\EnvelopeService;
use App\Support\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MatchesOpenApi;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Contrato OpenAPI (servido pelo app e lido pela referência interativa da central de ajuda) e as respostas de erro da API. */
class ApiReferenceTest extends TestCase
{
    use MatchesOpenApi, SendsEnvelopes;

    public function test_openapi_contract_covers_every_api_route_and_the_code_constants(): void
    {
        $spec = OpenApiSpec::document();
        $documented = [];
        foreach ($spec['paths'] as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $documented[] = strtoupper($method).' api/v1'.preg_replace('/\{id\}/', '{envelope}', $path);
            }
        }
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'api.') && ! str_starts_with((string) $r->getName(), 'api.public.') && ! str_starts_with((string) $r->getName(), 'api.openapi.'))
            ->flatMap(fn ($r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' '.$r->uri()))
            ->sort()->values()->all();
        sort($documented);
        $this->assertSame($routes, $documented, 'toda rota da API v1 precisa estar no contrato (e vice-versa)');

        $schemas = $spec['components']['schemas'];
        $this->assertSame(array_keys(Envelope::STATUS_LABELS), $schemas['EnvelopeStatus']['enum']);
        $this->assertSame(array_keys(Recipient::STATUS_LABELS), $schemas['RecipientStatus']['enum']);
        $this->assertSame(array_keys(Recipient::AUTH_METHODS), $schemas['AuthMethod']['enum']);
        $this->assertSame(array_keys(Recipient::TYPES), $schemas['RecipientType']['enum']);
        $this->assertSame(array_keys(Recipient::CHANNELS), $schemas['Channel']['enum']);
        $this->assertSame(array_keys(AuditEvent::ACTION_LABELS), $schemas['AuditEvent']['properties']['action']['enum']);
        $this->assertSame(Webhook::EVENTS, array_keys($spec['webhooks']));
        $this->assertSame(Webhook::EVENTS, array_keys(OpenApiSpec::EVENT_DESCRIPTIONS));
        $this->assertSame(EnvelopeApiController::DOCUMENT_KINDS, $spec['paths']['/envelopes/{id}/documents/{kind}']['get']['parameters'][1]['schema']['enum']);
        $this->assertSame(EnvelopeApiController::FIELD_TYPES, $schemas['FieldInput']['properties']['type']['enum']);
        $this->assertEmpty(array_diff(EnvelopeApiController::FIELD_TYPES, array_keys(Field::TYPES)));

        // Toda referência interna aponta para um componente que existe.
        $json = OpenApiSpec::json();
        preg_match_all('~"\$ref": "#/([^"]+)"~', $json, $refs);
        foreach (array_unique($refs[1]) as $ref) {
            $this->assertNotNull(data_get($spec, str_replace('/', '.', $ref)), "referência quebrada: {$ref}");
        }
        $this->assertSame('3.1.0', json_decode($json, true)['openapi']);
    }

    public function test_repository_copy_of_the_contract_is_up_to_date(): void
    {
        $this->assertFileExists(base_path('docs/openapi.yaml'));
        $this->assertSame(OpenApiSpec::repositoryYaml(), file_get_contents(base_path('docs/openapi.yaml')), 'docs/openapi.yaml desatualizado: rode php artisan api:spec');
        $this->artisan('api:spec --check')->assertExitCode(0);
    }

    public function test_api_rechecks_sender_permission_before_sending_an_existing_draft(): void
    {
        $sender = User::factory()->create(['role' => 'sender']);
        [, $token] = ApiToken::issue($sender, 'ERP');
        $this->withToken($token)->withHeader('Accept', 'application/json');
        $id = $this->post('/api/v1/envelopes', [
            'subject' => 'Contrato',
            'files' => [$this->fixturePdf()],
            'recipients' => [['name' => 'Maria', 'email' => 'maria@teste.test', 'auth_method' => 'link']],
        ])->assertCreated()->json('data.id');

        $sender->update(['role' => 'viewer']);
        $this->postJson(route('api.envelopes.send', $id))->assertForbidden();
        $this->assertDatabaseHas('envelopes', ['id' => $id, 'status' => 'created', 'sent_at' => null]);
    }

    public function test_envelope_without_subject_takes_the_first_document_name_without_extension(): void
    {
        [, $token] = ApiToken::issue(User::factory()->create(), 'ERP');
        $this->withToken($token)->withHeader('Accept', 'application/json');

        $this->post('/api/v1/envelopes', [
            'files' => [$this->fixturePdf('Acordo 0011691 Maria.pdf'), $this->fixturePdf('anexo.pdf')],
            'recipients' => [['name' => 'Maria', 'email' => 'maria@teste.test', 'auth_method' => 'link']],
        ])->assertCreated()->assertJsonPath('data.subject', 'Acordo 0011691 Maria');

        // Com o subject, vale o que veio.
        $this->post('/api/v1/envelopes', [
            'subject' => 'Contrato',
            'files' => [$this->fixturePdf()],
            'recipients' => [['name' => 'Maria', 'email' => 'maria@teste.test', 'auth_method' => 'link']],
        ])->assertCreated()->assertJsonPath('data.subject', 'Contrato');
    }

    public function test_contract_downloads(): void
    {
        // A referência interativa fica na central de ajuda (no site, fora do app), que lê este contrato.
        $json = $this->get('/api/openapi.json')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertSame('3.1.0', json_decode($json->getContent(), true)['openapi']);
        $yaml = $this->get('/api/openapi.yaml')->assertOk();
        $this->assertStringStartsWith('application/yaml', (string) $yaml->headers->get('Content-Type'));
        $this->assertStringContainsString('openapi: "3.1.0"', $yaml->getContent());
        $this->assertNull($json->headers->getCookies()[0] ?? null, 'o contrato não cria cookie');
    }

    public function test_api_errors_are_clear_and_expose_rate_limit_headers(): void
    {
        $owner = User::factory()->create();
        [, $token] = ApiToken::issue($owner, 'ERP');
        $h = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->withHeaders($h)->getJson('/api/v1/envelopes/01a1cc92-f28f-73b8-8dcc-f15232d31a3f')
            ->assertNotFound()->assertExactJson(['message' => 'Envelope não encontrado.']);
        $this->withHeaders($h)->getJson('/api/v1/nada')->assertNotFound()->assertJsonPath('message', 'Endpoint não encontrado. Confira o método e o caminho na referência da API.');
        $this->withHeaders($h)->getJson('/api/v1/envelopes?from_date=ontem')->assertStatus(422)->assertJsonValidationErrors('from_date');

        $id = $this->withHeaders($h)->post('/api/v1/envelopes', ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Maria', 'email' => 'maria@teste.test', 'auth_method' => 'email']]])
            ->assertCreated()->assertJsonPath('data.status', 'created')->json('data.id');
        $this->withHeaders($h)->deleteJson("/api/v1/envelopes/{$id}")->assertStatus(405)->assertHeader('Allow')->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Método não aceito neste endpoint.'));
        $this->withHeaders($h)->get("/api/v1/envelopes/{$id}/documents/xyz")->assertNotFound()->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Tipo de documento inválido.'));
        $this->withHeaders($h)->get("/api/v1/envelopes/{$id}/documents/signed")->assertNotFound()->assertJsonPath('message', 'Documento ainda não concluído.');

        // Remetente da mesma conta sem ser o dono: 403 com o motivo; visualizador não cria.
        $sender = User::factory()->create(['account_id' => $owner->account_id, 'role' => 'sender']);
        [, $senderToken] = ApiToken::issue($sender, 'Outro');
        $this->withHeaders(['Authorization' => "Bearer {$senderToken}", 'Accept' => 'application/json'])->getJson("/api/v1/envelopes/{$id}")
            ->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'só o remetente e os administradores'));
        $viewer = User::factory()->create(['account_id' => $owner->account_id, 'role' => 'viewer']);
        [, $viewerToken] = ApiToken::issue($viewer, 'Leitura');
        $this->withHeaders(['Authorization' => "Bearer {$viewerToken}", 'Accept' => 'application/json'])->post('/api/v1/envelopes', ['subject' => 'X'])
            ->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'não pode enviar envelopes'));

        // CORS: qualquer origem, sem cookies, com os cabeçalhos de limite legíveis pelo navegador (console da ajuda).
        $res = $this->withHeaders($h + ['Origin' => 'https://odsign.com.br'])->getJson('/api/v1/envelopes')->assertOk();
        $this->assertSame('*', $res->headers->get('Access-Control-Allow-Origin'));
        $this->assertStringContainsString('X-RateLimit-Remaining', (string) $res->headers->get('Access-Control-Expose-Headers'));
        $this->assertStringContainsString('Content-Disposition', (string) $res->headers->get('Access-Control-Expose-Headers'));
        $this->assertNotNull($res->headers->get('X-RateLimit-Limit'));

        // 429 em português, com Retry-After.
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(1)->by('teste-'.$r->user()?->id));
        $this->withHeaders($h)->getJson('/api/v1/envelopes')->assertOk();
        $this->withHeaders($h)->getJson('/api/v1/envelopes')->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Limite de requisições atingido.'));
    }

    protected function api(User $user, string $kind = 'personal'): static
    {
        [, $token] = ApiToken::issue($user, 'ERP', $kind);

        return $this->withToken($token)->withHeader('Accept', 'application/json');
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> token, método, endereço e mensagem */
    public static function unknownIds(): array
    {
        return [
            'modelo na API' => ['personal', 'GET', '/api/v1/templates/123', 'Modelo não encontrado.'],
            'usar um modelo na API' => ['personal', 'POST', '/api/v1/templates/contrato/envelopes', 'Modelo não encontrado.'],
            'envelope na API' => ['personal', 'GET', '/api/v1/envelopes/123', 'Envelope não encontrado.'],
            'modelo no app' => ['device', 'GET', '/api/app/templates/123', 'Modelo não encontrado.'],
            'contato no app' => ['device', 'DELETE', '/api/app/contacts/123', 'Contato não encontrado.'],
            'contato que não é um número' => ['device', 'DELETE', '/api/app/contacts/abc', 'Contato não encontrado.'],
            'contato com um número grande demais' => ['device', 'DELETE', '/api/app/contacts/99999999999999999999999', 'Contato não encontrado.'],
        ];
    }

    #[DataProvider('unknownIds')]
    public function test_an_unknown_id_is_not_found_and_the_message_says_what(string $kind, string $method, string $url, string $message): void
    {
        $user = User::factory()->create();
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            array_push($asked, ...array_filter($query->bindings, 'is_string'));
        });

        $this->api($user, $kind)->json($method, $url)->assertNotFound()->assertExactJson(['message' => $message]);
        // O PostgreSQL recusa comparar uma chave com um texto de outro formato (erro 500): a consulta nem chega a ele.
        $this->assertEmpty(array_intersect(['contrato', 'abc', '99999999999999999999999', ...(str_contains($url, 'contacts') ? [] : ['123'])], $asked));
    }

    public function test_an_unknown_id_is_not_found_on_the_site_too(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['contacts.destroy', 'folders.destroy', 'settings.users.destroy', 'settings.webhooks.destroy', 'templates.destroy'] as $route) {
            $this->delete(route($route, 'abc'))->assertNotFound();
            $this->delete(route($route, '99999999999999999999999'))->assertNotFound();
        }
    }

    /** O mapa de rotas vai em toda página: uma regra que valesse para todas as rotas (Route::pattern) se repetiria em cada uma. */
    public function test_each_route_only_carries_the_rules_of_its_own_parameters(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertSame([], array_values(array_diff(array_keys($route->wheres), $route->parameterNames())), $route->uri());
        }
    }

    public function test_the_list_filters_accept_the_formats_of_the_contract(): void
    {
        $user = User::factory()->create();
        Tenant::set($user->account_id);
        foreach (['2026-12-01 01:30:00' => '22h30 de 30/11 em Brasília', '2026-12-01 04:00:00' => '1h de 01/12 em Brasília'] as $utc => $subject) {
            $id = app(EnvelopeService::class)->createDraft($user)->id;
            DB::table('envelopes')->where('id', $id)->update(['subject' => $subject, 'updated_at' => $utc]);
        }
        Tenant::clear();
        $api = $this->api($user);
        $found = fn (string $from) => $api->getJson('/api/v1/envelopes?from_date='.urlencode($from))->assertOk()->json('meta.total');

        $this->assertSame(2, $found('2026-12-01'), 'sem fuso, vale UTC');
        $this->assertSame(1, $found('2026-12-01T00:00:00-03:00'), 'o fuso informado vale');
        $this->assertSame(1, $found('2026-12-01T03:00:00Z'));
        $this->assertSame(2, $found('@'.Carbon::parse('2026-12-01 00:00:00')->timestamp));
        $this->assertSame(2, $found('2026-W48-2'));
        $api->getJson('/api/v1/envelopes?status[]=sent')->assertStatus(422)->assertJsonValidationErrors('status');
        $api->getJson('/api/v1/templates?q[]=x')->assertStatus(422)->assertJsonValidationErrors('q');
    }

    public function test_the_summary_of_several_errors_is_in_portuguese(): void
    {
        $api = $this->api(User::factory()->create());
        $api->post('/api/v1/envelopes', ['files' => [$this->fixturePdf()], 'recipients' => [['name' => '', 'email' => 'x']]])
            ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_ends_with($m, '(e mais 1 erro)'));
        $api->post('/api/v1/envelopes', ['recipients' => [['name' => '', 'email' => 'x']]])
            ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_ends_with($m, '(e mais 2 erros)'));
    }

    public function test_an_internal_failure_is_told_in_portuguese_without_details(): void
    {
        config(['app.debug' => false]);
        $this->app->instance(EnvelopeService::class, \Mockery::mock(EnvelopeService::class, fn ($mock) => $mock->shouldReceive('createDraft')->andThrow(new \RuntimeException('detalhe interno'))));
        $this->api(User::factory()->create())->post('/api/v1/envelopes', ['files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test']]])
            ->assertStatus(500)->assertExactJson(['message' => 'Não foi possível concluir agora por um erro interno. Tente de novo em alguns minutos.']);
    }

    public function test_the_limit_of_requests_is_of_who_uses_the_token(): void
    {
        [$ana, $bruno] = [User::factory()->create(), User::factory()->create()];
        $left = function (string $token, string $url = '/api/v1/envelopes', string $ip = '200.1.1.1') {
            $this->app['auth']->forgetGuards();

            return (int) $this->withServerVariables(['REMOTE_ADDR' => $ip])->getJson($url, ['Authorization' => "Bearer {$token}"])->headers->get('X-RateLimit-Remaining');
        };
        [$erp, $second, $phone, $tablet, $other] = [ApiToken::issue($ana, 'ERP')[1], ApiToken::issue($ana, 'Planilha')[1], ApiToken::issue($ana, 'iPhone', 'device')[1], ApiToken::issue($ana, 'iPad', 'device')[1], ApiToken::issue($bruno, 'ERP')[1]];

        $this->assertSame(119, $left($erp));
        $this->assertSame(118, $left($erp, ip: '200.9.9.9'), 'o mesmo usuário por outro endereço');
        $this->assertSame(117, $left($second), 'outro token do mesmo usuário');
        $this->assertSame(119, $left($other), 'outro usuário pelo mesmo endereço');
        $this->assertSame([119, 119], [$left($phone, '/api/app/me'), $left($tablet, '/api/app/me')], 'cada aparelho');
        // Quem tenta adivinhar um token divide o limite do endereço, com qualquer palpite.
        $this->assertSame([119, 118], [$left('ods_palpite1', ip: '200.7.7.7'), $left('ods_palpite2', ip: '200.7.7.7')]);
    }

    /** As respostas da API em cada situação, campo a campo, contra o contrato que os sistemas dos clientes leem. */
    public function test_real_responses_match_the_contract(): void
    {
        $this->whatsappReady();
        $user = User::factory()->create();
        $differences = [];
        $check = function (string $schema, string $case, TestResponse $res, string $key = 'data') use (&$differences) {
            $this->assertTrue($res->isSuccessful(), "{$case}: {$res->getContent()}");
            $value = $key === '' ? $res->json() : $res->json($key);
            foreach ($schema === 'AuditEvent' ? $value : [$value] as $item) {
                array_push($differences, ...array_map(fn (string $e) => "{$case}: {$e}", $this->contractErrors($item, $schema)));
            }

            return $res;
        };
        $api = fn () => $this->api($user);
        $create = fn (array $over = []) => $api()->post('/api/v1/envelopes', $over + ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link']], 'send' => '1']);

        $check('AccountInfo', 'conta', $api()->getJson('/api/v1/account'));
        Tenant::set($user->account_id);
        $service = app(EnvelopeService::class);
        $blank = $service->createDraft($user);
        $service->syncRecipients($blank, [['type' => 'signer', 'name' => null, 'email' => null]], false);
        $template = $service->createDraft($user, template: true);
        $service->addDocument($template, $this->fixturePdf());
        $service->syncRecipients($template, [['type' => 'signer', 'role_name' => 'Cliente', 'auth_method' => 'link'], ['type' => 'signer', 'name' => 'Empresa', 'email' => 'empresa@teste.test']], false);
        Tenant::clear();
        $check('Envelope', 'rascunho em branco', $api()->getJson("/api/v1/envelopes/{$blank->id}"));
        $full = $check('Envelope', 'enviado com tudo', $create(['recipients' => [
            ['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_methods' => ['signature', 'email'], 'require_tax_id' => '1', 'sign_as' => ['party', 'other'], 'sign_as_label' => 'Síndico', 'initials' => '1', 'attachment_requests' => [['name' => 'RG']]],
            ['name' => 'Bia', 'phone' => '11987654321', 'channel' => 'whatsapp', 'auth_method' => 'link'],
            ['name' => 'Caio', 'email' => 'caio@teste.test', 'type' => 'cc'], ['name' => 'Davi', 'email' => 'davi@teste.test', 'type' => 'viewer'],
        ]]));
        $this->travel(6)->minutes(); // um aviso repetido espera uns minutos
        $check('Message', 'reenviar', $api()->postJson('/api/v1/envelopes/'.$full->json('data.id').'/resend'), '');
        $done = $check('Envelope', 'com campos', $create(['fields' => [['recipient_index' => 0, 'type' => 'text', 'page' => 1, 'x' => 72, 'y' => 400, 'required' => '0']], 'recipients' => [['name' => 'Eva', 'email' => 'eva@teste.test', 'auth_method' => 'link']]]))->json('data.id');
        $this->signAs($this->tokenFrom($this->mailsTo('eva@teste.test')->first()));
        $check('Envelope', 'concluído', $api()->getJson("/api/v1/envelopes/{$done}"));
        $check('AuditEvent', 'eventos', $api()->getJson("/api/v1/envelopes/{$done}/audit-events"));
        $correcting = $create()->json('data.id');
        Tenant::set($user->account_id);
        $service->correct(Envelope::findOrFail($correcting));
        Tenant::clear();
        $check('Envelope', 'em correção', $api()->getJson("/api/v1/envelopes/{$correcting}"));
        $check('Envelope', 'anulado', $api()->postJson('/api/v1/envelopes/'.$create()->json('data.id').'/void', ['reason' => 'Valores revisados']));
        $check('EnvelopeList', 'lista', $api()->getJson('/api/v1/envelopes'), '');
        $check('Template', 'modelo', $api()->getJson("/api/v1/templates/{$template->id}"));
        $check('TemplateList', 'lista de modelos', $api()->getJson('/api/v1/templates'), '');
        $check('Envelope', 'de um modelo', $api()->postJson("/api/v1/templates/{$template->id}/envelopes"));

        $this->assertSame([], array_values(array_unique($differences)));
        // Os exemplos do próprio contrato seguem as mesmas regras.
        $this->assertSame([], [...$this->contractErrors(OpenApiSpec::exampleEnvelope(), 'Envelope'), ...$this->contractErrors(OpenApiSpec::exampleTemplate(), 'Template'), ...$this->contractErrors(OpenApiSpec::exampleAccount(), 'AccountInfo')]);
    }

    /** O contrato diz que nada fica salvo quando o envio pedido na criação não acontece, e é o que acontece. */
    public function test_a_refused_sending_saves_nothing(): void
    {
        $this->api(User::factory()->create())->post('/api/v1/envelopes', ['subject' => 'X', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test']], 'send' => '1'])
            ->assertStatus(422)->assertJsonPath('errors.envelope.0', 'Escolha a forma de autenticação de Ana.');

        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());
        $this->assertStringNotContainsString('salvo como rascunho', (string) preg_replace('/\\\\n|\s+/', ' ', OpenApiSpec::json()));
    }
}
