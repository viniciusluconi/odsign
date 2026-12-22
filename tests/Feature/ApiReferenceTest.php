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
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Contrato OpenAPI (servido pelo app e lido pela referência interativa da central de ajuda) e as respostas de erro da API. */
class ApiReferenceTest extends TestCase
{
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
}
