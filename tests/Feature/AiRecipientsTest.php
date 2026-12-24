<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Jobs\ExtractRecipients;
use App\Jobs\ReadUploadedDocuments;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\AiReading;
use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\User;
use App\Services\Ai\AiReadingFailed;
use App\Services\Ai\AiReadings;
use App\Services\Ai\AnthropicReader;
use App\Services\Ai\DocumentReader;
use App\Services\FeatureManager;
use App\Services\Storage\DocumentStorage;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Preencher com IA (11/12/2026, docs/integracoes/anthropic.md): a IA lê o documento e sugere só quem assina; a tela confere
 * e envia. Aqui a Anthropic é trocada por um leitor falso (nenhuma chamada sai do teste).
 */
class AiRecipientsTest extends TestCase
{
    /** Resposta do leitor falso, no esquema de RecipientExtractor::schema. */
    protected array $answer = [];

    protected ?\Throwable $failure = null;

    /** @var list<array{model: string, pdf: string}> */
    protected array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(DocumentReader::class, new class($test) implements DocumentReader
        {
            public function __construct(protected AiRecipientsTest $test) {}

            public function read(string $apiKey, string $model, string $system, string $pdf, string $instruction, array $schema, int $timeout): array
            {
                return $this->test->fakeRead($model, $pdf);
            }
        });
        $this->answer = [
            'document_type' => 'Contrato de locação residencial',
            'signers' => [
                ['name' => 'Maria da Silva', 'tax_id' => '529.982.247-25', 'email' => 'MARIA@EXEMPLO.COM.BR', 'phone' => '(11) 99876-5432', 'roles' => ['lessor', 'approve'], 'role_label' => null, 'represents' => null, 'reason' => 'Locadora na qualificação (pág. 1) e assina na pág. 3', 'page' => 1, 'excerpt' => 'MARIA DA SILVA, brasileira, CPF 529.982.247-25', 'low_confidence' => []],
                ['name' => 'João Souza', 'tax_id' => '111.111.111-12', 'email' => null, 'phone' => null, 'roles' => ['lessee'], 'role_label' => null, 'represents' => null, 'reason' => 'Locatário', 'page' => 1, 'excerpt' => null, 'low_confidence' => ['name']],
                ['name' => null, 'tax_id' => null, 'email' => null, 'phone' => null, 'roles' => ['witness'], 'role_label' => null, 'represents' => null, 'reason' => 'Testemunha 1 sem nome no documento', 'page' => 3, 'excerpt' => null, 'low_confidence' => []],
            ],
            'mentioned' => [['name' => 'Dr. Carlos Lima', 'reason' => 'Advogado da locadora, não assina']],
        ];
    }

    /** Chamado pelo leitor falso. */
    public function fakeRead(string $model, string $pdf): array
    {
        $this->calls[] = ['model' => $model, 'pdf' => $pdf];
        if ($this->failure) {
            throw $this->failure;
        }

        return ['data' => $this->answer, 'model' => $model, 'input_tokens' => 4000, 'output_tokens' => 600];
    }

    protected function enableAi(): void
    {
        Feature::where('key', 'envelopes.ai_recipients')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        Integration::create(['type' => 'anthropic', 'active' => true, 'credentials' => ['api_key' => 'sk-ant-teste', 'model' => '']]);
    }

    protected function draftWithDocument(User $user): Envelope
    {
        $response = $this->actingAs($user)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env->fresh();
    }

    public function test_hidden_until_the_feature_and_the_integration_are_on(): void
    {
        $user = User::factory()->create();
        $env = $this->draftWithDocument($user);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.shown', false));
        $this->postJson(route('envelopes.ai.start', $env))->assertStatus(422);

        // Funcionalidade ligada, sem a integração: continua escondida.
        Feature::where('key', 'envelopes.ai_recipients')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.shown', false));

        Integration::create(['type' => 'anthropic', 'active' => true, 'credentials' => ['api_key' => 'sk-ant-teste']]);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.shown', true)->where('ai.available', true));
        $this->assertSame([], $this->calls);
    }

    public function test_each_document_added_leaves_the_question_until_it_is_answered(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        $draft = fn ($response) => Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $asks = fn (Envelope $env, ?string $status) => $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.extraction.status', $status));

        // Envelope vazio (botão Enviar documento): nada a perguntar até entrar um documento.
        $env = $draft($this->actingAs($user)->post(route('envelopes.store')));
        $this->assertNull($env->ai_extraction);
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk()->assertJsonPath('ask_ai', true);
        $asks($env, 'offered');
        $asks($env, 'offered'); // recarregar a tela não perde a pergunta
        $this->assertSame([], $this->calls, 'nenhum documento vai para a IA sem a resposta');

        // Preencher manualmente: ela só volta com outro documento.
        $this->deleteJson(route('envelopes.ai.discard', $env))->assertOk();
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.extraction', null));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $asks($env, 'offered');
        $this->postJson(route('envelopes.ai.start', $env))->assertOk()->assertJsonPath('ai.status', 'done');

        // Arquivo solto no Início: o envelope já nasce com a pergunta.
        $asks($draft($this->post(route('envelopes.store'), ['files' => [$this->fixturePdf()]])), 'offered');
        $id = $this->postJson(route('envelopes.store'), ['files' => [$this->fixturePdf()]])->assertCreated()->json('id');
        $asks(Envelope::findOrFail($id), 'offered');
    }

    public function test_the_question_does_not_replace_a_reading_nor_appear_where_the_ai_cannot_read(): void
    {
        $user = User::factory()->create();
        $add = fn (Envelope $env) => $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        // IA desligada: o envio de sempre.
        $env = $this->draftWithDocument($user);
        $this->assertNull($env->ai_extraction);

        $this->enableAi();
        // A IA lendo, ou com o resultado ainda fora da tela: ele continua, e a tela pergunta depois.
        foreach (['reading', 'done'] as $status) {
            $reading = ['status' => $status, 'reading_id' => 7, 'started_at' => now()->toIso8601String()];
            $env->forceFill(['ai_extraction' => $reading])->save();
            $add($env)->assertJsonPath('ask_ai', true);
            $this->assertEquals($reading, $env->fresh()->ai_extraction);
        }
        $env->forceFill(['ai_extraction' => ['status' => 'failed', 'error' => 'x']])->save();
        $add($env);
        $this->assertSame(['status' => 'offered'], $env->fresh()->ai_extraction);

        // Modelo e correção de um envelope enviado.
        $env->forceFill(['ai_extraction' => null, 'is_template' => true])->save();
        $add($env)->assertJsonPath('ask_ai', false);
        $env->forceFill(['is_template' => false, 'status' => 'correct'])->save();
        $add($env)->assertJsonPath('ask_ai', false);
        $this->assertNull($env->fresh()->ai_extraction);

        // Sem leituras no mês, e com a IA desligada pelo administrador.
        $plan = Plan::factory()->create(['max_envelopes_month' => 0]);
        $none = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $this->assertNull($this->draftWithDocument($none)->ai_extraction);
        $user->account->forceFill(['settings' => ['ai' => ['enabled' => false]]])->save();
        $this->assertNull($this->draftWithDocument($user->fresh())->ai_extraction);
    }

    public function test_reads_the_document_and_suggests_only_who_signs(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        // Contato da conta com o CPF do locatário: completa o celular que o documento não traz.
        Contact::create(['account_id' => $user->account_id, 'name' => 'João Souza', 'email' => null, 'phone' => '5521988887777', 'tax_id' => '11144477735']);
        $this->answer['signers'][1]['tax_id'] = '111.444.777-35';
        $env = $this->draftWithDocument($user);

        $res = $this->postJson(route('envelopes.ai.start', $env))->assertOk();
        $res->assertJsonPath('ai.status', 'done')->assertJsonPath('ai.document_type', 'Contrato de locação residencial');
        $this->assertSame('claude-haiku-5-5', $this->calls[0]['model'], 'o Haiku é o modelo padrão');
        $this->assertStringStartsWith('%PDF', $this->calls[0]['pdf']);

        [$maria, $joao, $witness] = $res->json('ai.recipients');
        $this->assertSame('maria@exemplo.com.br', $maria['email']);
        $this->assertSame('5511998765432', $maria['phone']);
        $this->assertSame('52998224725', $maria['tax_id']);
        $this->assertSame(['lessor'], $maria['roles'], 'ação (approve) e códigos fora da lista não entram como qualificação');
        $this->assertEqualsCanonicalizing(['name', 'email', 'phone', 'roles', 'tax_id'], $maria['ai']);

        $this->assertSame('5521988887777', $joao['phone']);
        $this->assertSame(['phone'], $joao['contact'], 'o celular veio da agenda, não da IA');
        $this->assertNotContains('phone', $joao['ai']);
        $this->assertSame(['name'], $joao['check']);

        $this->assertNull($witness['name']);
        $this->assertSame(['witness'], $witness['roles']);
        $this->assertSame([['name' => 'Dr. Carlos Lima', 'reason' => 'Advogado da locadora, não assina']], $res->json('ai.mentioned'));

        $reading = AiReading::sole();
        $this->assertSame('done', $reading->status);
        $this->assertSame(3, $reading->suggested);
        $this->assertSame(4000, $reading->input_tokens);
        $this->assertEqualsWithDelta((4000 * 0.10 + 600 * 0.50) / 1_000_000, $reading->cost_usd, 0.000001);
        $this->getJson(route('envelopes.ai.status', $env))->assertJsonCount(3, 'ai.recipients');
    }

    public function test_tax_id_with_a_wrong_check_digit_is_dropped_and_flagged(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        $env = $this->draftWithDocument($user);
        $joao = $this->postJson(route('envelopes.ai.start', $env))->json('ai.recipients.1');
        $this->assertNull($joao['tax_id']);
        $this->assertContains('tax_id', $joao['check']);
        $this->assertNotContains('tax_id', $joao['ai']);
    }

    public function test_failure_falls_back_to_manual_without_blocking(): void
    {
        $this->enableAi();
        $this->failure = new AiReadingFailed('A Anthropic recusou a chave da API.');
        $user = User::factory()->create();
        $env = $this->draftWithDocument($user);

        $this->postJson(route('envelopes.ai.start', $env))->assertOk()
            ->assertJsonPath('ai.status', 'failed')
            ->assertJsonPath('ai.error', 'Não consegui ler os destinatários deste documento. Preencha abaixo.');
        $reading = AiReading::sole();
        $this->assertSame('failed', $reading->status);
        $this->assertStringContainsString('recusou a chave', $reading->error);
        // Falha antes de a IA ler não conta no limite do mês.
        $this->assertSame(0, app(AiReadings::class)->usedThisMonth($user->account_id));
    }

    public function test_monthly_limit_is_one_and_a_half_times_the_envelopes(): void
    {
        $this->enableAi();
        $plan = Plan::factory()->create(['max_envelopes_month' => 2]);
        $user = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draftWithDocument($user);

        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.remaining', 3));
        foreach (range(1, 3) as $_) {
            $this->postJson(route('envelopes.ai.start', $env))->assertOk();
        }
        $this->postJson(route('envelopes.ai.start', $env))->assertStatus(422)->assertJsonValidationErrors('ai');
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.available', false)->where('ai.remaining', 0));
        $this->assertCount(3, $this->calls);
    }

    public function test_account_admin_can_turn_ai_off_for_the_account(): void
    {
        $this->enableAi();
        $admin = User::factory()->create(['role' => 'admin']);
        $env = $this->draftWithDocument($admin);
        $this->put(route('settings.account.update'), ['name' => 'Empresa', 'ai' => ['enabled' => false]])->assertSessionHasNoErrors();
        $this->assertFalse($admin->account->fresh()->setting('ai.enabled'));
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.shown', false));
        $this->postJson(route('envelopes.ai.start', $env))->assertStatus(422);
    }

    public function test_home_send_with_ai_creates_the_envelope_already_reading(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        $response = $this->actingAs($user)->post(route('envelopes.store'), ['ai' => 1, 'files' => [$this->fixturePdf()]])->assertRedirect();
        $env = Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $this->assertSame('done', $env->ai_extraction['status']);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('ai.extraction.status', 'done')->has('ai.extraction.recipients', 3));
    }

    public function test_suggestions_are_erased_on_discard_and_on_send(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        $env = $this->draftWithDocument($user);
        $this->postJson(route('envelopes.ai.start', $env))->assertOk();
        $this->deleteJson(route('envelopes.ai.discard', $env))->assertOk();
        $this->assertNull($env->fresh()->ai_extraction);

        $this->postJson(route('envelopes.ai.start', $env))->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato', 'send' => true,
            'recipients' => [['type' => 'signer', 'name' => 'Maria da Silva', 'email' => 'maria@exemplo.com.br', 'routing_order' => 1, 'auth_methods' => ['link']]],
        ])->assertSessionHasNoErrors();
        $env->refresh();
        $this->assertSame('sent', $env->status);
        $this->assertNull($env->ai_extraction);
        // A leitura de um envelope enviado não começa.
        $this->postJson(route('envelopes.ai.start', $env))->assertStatus(422);
    }

    /** O app do celular desta pessoa: o token do aparelho e, no me, se a IA aparece. */
    protected function device(User $user): string
    {
        return ApiToken::issue($user, 'App do celular', 'device')[1];
    }

    public function test_apps_read_the_documents_before_sending_and_nothing_is_left(): void
    {
        $user = User::factory()->create();
        $app = $this->withToken($this->device($user));
        $app->getJson('/api/app/me')->assertJsonPath('data.features.ai_recipients', ['available' => false, 'locked' => null, 'reason' => null]);
        $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertStatus(422)->assertJsonValidationErrors('ai');

        $this->enableAi();
        $app->getJson('/api/app/me')->assertJsonPath('data.features.ai_recipients.available', true)->assertJsonPath('data.sign_roles.0', ['key' => 'party', 'label' => 'Parte'])
            ->assertJsonMissing(['key' => 'approve']);
        $started = $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf(), $this->fixturePdf()]])->assertCreated()
            ->assertJsonPath('data.status', 'done')->assertJsonPath('data.recipients.0.email', 'maria@exemplo.com.br')->assertJsonCount(1, 'data.mentioned');
        $id = $started->json('data.id');
        $reading = AiReading::sole();
        $this->assertSame([$id, 'done', 4, 3], [$reading->id, $reading->status, $reading->pages, $reading->suggested], 'os dois documentos, juntos');
        $this->assertNull($reading->envelope_id);
        $this->assertSame(1, app(AiReadings::class)->usedThisMonth($user->account_id));
        $app->getJson("/api/app/ai-readings/{$id}")->assertOk()->assertJsonCount(3, 'data.recipients');

        // Nem rascunho na lista, nem documento guardado, nem nomes no registro de atividades ou no cache sem cifra.
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());
        $this->assertSame([], app(DocumentStorage::class)->disk()->allFiles('envelopes'));
        $this->assertStringNotContainsString('Maria', (string) Cache::get("ai-upload:{$id}"));
        $this->assertSame(['ai_requested', 'ai_suggested'], ActivityLog::where('account_id', $user->account_id)->whereLike('action', 'ai_%')->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString('Maria', ActivityLog::whereLike('action', 'ai_%')->get()->toJson());

        $app->deleteJson("/api/app/ai-readings/{$id}")->assertNoContent();
        $this->assertNull(Cache::get("ai-upload:{$id}"));
        $app->getJson("/api/app/ai-readings/{$id}")->assertOk()->assertJsonPath('data.status', 'failed');
    }

    public function test_app_reading_belongs_to_who_asked_and_a_broken_file_does_not_count(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        $app = $this->withToken($this->device($user));
        $app->postJson('/api/app/ai-readings', ['files' => [UploadedFile::fake()->createWithContent('contrato.pdf', "%PDF-1.4\nisto não é um PDF")]])->assertStatus(422);
        $app->postJson('/api/app/ai-readings', [])->assertStatus(422)->assertJsonValidationErrors('files');
        $this->assertSame(0, AiReading::count());
        $id = $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertCreated()->json('data.id');

        $colleague = User::factory()->create(['account_id' => $user->account_id]);
        $other = $this->withToken($this->device($colleague));
        $other->getJson("/api/app/ai-readings/{$id}")->assertNotFound();
        $other->deleteJson("/api/app/ai-readings/{$id}")->assertNotFound();
        $other->getJson('/api/app/ai-readings/abc')->assertNotFound();
        $viewer = $this->withToken($this->device(User::factory()->role('viewer')->create(['account_id' => $user->account_id])));
        $viewer->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertForbidden();
        $viewer->getJson('/api/app/me')->assertJsonPath('data.features.ai_recipients.available', false);
    }

    public function test_app_reading_that_fails_is_cancelled_or_waits_too_long_leaves_the_manual_way(): void
    {
        $this->enableAi();
        $user = User::factory()->create();
        $app = $this->withToken($this->device($user));
        $this->failure = new AiReadingFailed('A Anthropic recusou a chave da API.');
        $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertCreated()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'Não consegui ler os destinatários deste documento. Preencha abaixo.');
        $this->assertStringContainsString('recusou a chave', AiReading::sole()->error);
        $this->assertSame([], app(DocumentStorage::class)->disk()->allFiles('envelopes'));

        // A fila ainda não pegou a leitura: os documentos esperam cifrados, e cancelar os apaga antes de irem para a IA.
        $this->failure = null;
        Queue::fake();
        $calls = count($this->calls);
        $id = $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertCreated()->assertJsonPath('data.status', 'reading')->json('data.id');
        $disk = app(DocumentStorage::class)->disk();
        [$waiting] = $disk->allFiles('envelopes');
        $this->assertStringStartsWith("envelopes/{$user->account_id}/", $waiting, 'na pasta da conta, que sai com ela');
        $this->assertStringNotContainsString('%PDF', (string) $disk->get($waiting));
        $app->deleteJson("/api/app/ai-readings/{$id}")->assertNoContent();
        $this->assertSame([], $disk->allFiles('envelopes'));
        app()->call([new ReadUploadedDocuments($id), 'handle']);
        $this->assertCount($calls, $this->calls, 'cancelada: nada vai para a IA');
        $this->assertSame('failed', AiReading::findOrFail($id)->status);

        // Sem resposta da fila, a leitura vira falha e o documento sai; o que sobrar, na limpeza do servidor.
        $id = $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->json('data.id');
        $this->travel(6)->minutes();
        $app->getJson("/api/app/ai-readings/{$id}")->assertJsonPath('data.status', 'failed');
        $this->assertSame([], $disk->allFiles('envelopes'));
        $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertCreated();
        touch($disk->path($disk->allFiles('envelopes')[0]), now()->getTimestamp());
        $this->artisan('system:prune');
        $this->assertCount(1, $disk->allFiles('envelopes'));
        $this->travel(2)->hours();
        $this->artisan('system:prune');
        $this->assertSame([], $disk->allFiles('envelopes'));
        // O agendador ou o armazenamento parado por dias não deixa documento para trás: uma vez por dia, a limpeza vê todas as contas.
        $app->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertCreated();
        $this->travel(4)->days();
        $this->travelTo(now()->setTime(5, 20));
        $this->artisan('system:prune');
        $this->assertCount(1, $disk->allFiles('envelopes'));
        $this->travelTo(now()->setTime(6, 20));
        $this->artisan('system:prune');
        $this->assertSame([], $disk->allFiles('envelopes'));
    }

    public function test_apps_send_the_role_of_who_signs(): void
    {
        $user = User::factory()->create();
        $app = $this->withToken($this->device($user));
        $send = fn (array $roles, ?string $label = null) => $app->postJson('/api/app/envelopes', [
            'subject' => 'Contrato', 'files' => [$this->fixturePdf()],
            'recipients' => [['name' => 'Maria da Silva', 'email' => 'maria@exemplo.com.br', 'sign_as' => $roles, 'sign_as_label' => $label]],
        ]);
        $send(['surety', 'witness'])->assertCreated()->assertJsonPath('data.recipients.0.sign_as', ['surety', 'witness']);
        $send(['other'], 'Curadora')->assertCreated()->assertJsonPath('data.recipients.0.sign_as_label', 'Curadora');
        $send(['inexistente'])->assertStatus(422);
    }

    public function test_long_documents_send_only_the_first_and_last_pages(): void
    {
        $this->enableAi();
        config(['ai.max_pages' => 1, 'ai.head_pages' => 1, 'ai.tail_pages' => 0]);
        $user = User::factory()->create();
        $env = $this->draftWithDocument($user); // 2 páginas
        $this->postJson(route('envelopes.ai.start', $env))->assertOk();
        $reading = AiReading::sole();
        $this->assertSame(2, $reading->pages);
        $this->assertSame(1, $reading->pages_sent);
    }

    public function test_real_document_test_command_scores_against_the_answer_key(): void
    {
        $this->enableAi();
        $dir = sys_get_temp_dir().'/ai-test-'.uniqid();
        mkdir($dir);
        copy(base_path('tests/Fixtures/contrato-teste.pdf'), "{$dir}/locacao.pdf");
        $key = ['locacao.pdf' => ['signers' => [
            ['name' => 'Maria da Silva', 'tax_id' => '529.982.247-25', 'email' => 'maria@exemplo.com.br', 'phone' => '11998765432', 'roles' => ['lessor']],
            ['name' => 'João Souza', 'tax_id' => null, 'email' => null, 'phone' => null, 'roles' => ['lessee']],
            ['name' => null, 'roles' => ['witness']],
        ]]];
        file_put_contents("{$dir}/gabarito.json", json_encode($key));
        try {
            $this->artisan('ai:test-recipients', ['dir' => $dir, '--out' => "{$dir}/r.json"])->expectsOutputToContain('Resultado: passou.')->assertSuccessful();
            $report = json_decode((string) file_get_contents("{$dir}/r.json"), true);
            $this->assertSame(1, $report['totals']['list_ok']);
            $this->assertSame(0, $report['totals']['invented']);

            // O gabarito diz que a Maria não tem e-mail no documento: a IA trouxe um, e isso é inventar (tolerância zero).
            $key['locacao.pdf']['signers'][0]['email'] = null;
            file_put_contents("{$dir}/gabarito.json", json_encode($key));
            $this->artisan('ai:test-recipients', ['dir' => $dir])->expectsOutputToContain('[falha] Nenhum dado inventado')->assertFailed();
        } finally {
            array_map('unlink', glob("{$dir}/*"));
            rmdir($dir);
        }
    }

    public function test_a_stuck_reading_fails_and_stops_counting_against_the_limit(): void
    {
        $this->enableAi();
        $plan = Plan::factory()->create(['max_envelopes_month' => 1]);
        $user = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $env = $this->draftWithDocument($user);
        // A fila caiu no meio: a leitura ficou "pendente" e o envelope, "lendo", há mais tempo que o limite.
        $reading = AiReading::create(['account_id' => $user->account_id, 'user_id' => $user->id, 'envelope_id' => $env->id, 'status' => 'pending', 'model' => 'claude-haiku-5-5']);
        $env->forceFill(['ai_extraction' => ['status' => 'reading', 'reading_id' => $reading->id, 'started_at' => now()->subMinutes(10)->toIso8601String()]])->save();
        AiReading::whereKey($reading->id)->update(['created_at' => now()->subMinutes(10)]);
        $this->assertSame(0, app(AiReadings::class)->usedThisMonth($user->account_id), 'a pendente sem resposta não conta');

        $this->getJson(route('envelopes.ai.status', $env))->assertJsonPath('ai.status', 'failed');
        $this->assertSame('failed', $reading->fresh()->status);
        $this->assertSame('failed', $env->fresh()->ai_extraction['status']);
        // O limite (2 leituras) segue inteiro: a próxima leitura sai.
        $this->postJson(route('envelopes.ai.start', $env))->assertOk()->assertJsonPath('ai.status', 'done');
    }

    /** docs/integracoes/anthropic.md › Privacidade: só as sugestões, até aplicar ou enviar; no registro de atividades, a contagem. */
    public function test_nothing_read_from_the_document_goes_to_the_activity_log(): void
    {
        $this->enableAi();
        $env = $this->draftWithDocument(User::factory()->create());
        $this->postJson(route('envelopes.ai.start', $env))->assertOk()->assertJsonPath('ai.status', 'done');
        $this->deleteJson(route('envelopes.ai.discard', $env))->assertOk();

        $log = ActivityLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE);
        foreach (['ai_extraction', 'Maria da Silva', '52998224725', 'brasileira', 'Carlos Lima'] as $read) {
            $this->assertStringNotContainsString($read, $log);
        }
        $this->assertSame(['suggested' => 3], ActivityLog::where('action', 'ai_suggested')->sole()->changes);
    }

    public function test_readings_already_in_the_activity_log_are_removed(): void
    {
        $env = $this->draftWithDocument(User::factory()->create());
        $log = fn (array $changes) => ActivityLog::create(['action' => 'updated', 'account_id' => $env->account_id, 'target_type' => 'Envelope', 'target_id' => $env->id, 'changes' => $changes]);
        $only = $log(['ai_extraction' => ['status' => 'done', 'recipients' => [['name' => 'Maria da Silva']]]]);
        $both = $log(['subject' => 'Locação “São João”', 'ai_extraction' => ['status' => 'done']]);
        $other = $log(['subject' => 'Fala de ai_extraction no assunto']);

        (require database_path('migrations/2026_12_23_100001_remove_ai_readings_from_activity_log.php'))->up();

        $this->assertNull($only->fresh()->changes);
        $this->assertSame(['subject' => 'Locação “São João”'], $both->fresh()->changes);
        $this->assertSame(['subject' => 'Fala de ai_extraction no assunto'], $other->fresh()->changes);
    }

    /** Os convites de todos esperam na mesma fila: a leitura desiste no tempo dela, sempre antes do limite que encerra a fila. */
    public function test_a_reading_without_an_answer_gives_up_in_time(): void
    {
        // Um servidor que aceita a conexão e nunca responde.
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        putenv('ANTHROPIC_BASE_URL=http://'.stream_socket_get_name($silent, false));
        try {
            (new AnthropicReader)->read('sk-ant-teste', 'claude-haiku-5-5', 's', '%PDF-1.4', 'i', ['type' => 'object', 'additionalProperties' => false], 1);
            $this->fail('sem resposta');
        } catch (AiReadingFailed $e) {
            $this->assertSame('Sem resposta da API da Anthropic (tempo esgotado ou falha de conexão).', $e->getMessage());
        } finally {
            putenv('ANTHROPIC_BASE_URL');
        }
        $asked = 0;
        while (@stream_socket_accept($silent, 0)) {
            $asked++;
        }
        fclose($silent);
        $this->assertSame(1, $asked, 'a espera que se esgotou não recomeça');

        foreach ([60, 90] as $seconds) {
            config(['ai.timeout' => $seconds]);
            $this->assertGreaterThanOrEqual($seconds + 60, (new ExtractRecipients(1))->timeout);
        }
    }

    public function test_an_overloaded_api_gets_a_second_try_within_the_same_time(): void
    {
        Sleep::fake();
        $api = new class implements ClientInterface
        {
            public int $requests = 0;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $answer = ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5', 'content' => [['type' => 'text', 'text' => '{"signers":[]}']], 'stop_reason' => 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];

                return ++$this->requests % 2 ? new Response(529, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}')
                    : new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($answer));
            }
        };
        $reader = new class($api) extends AnthropicReader
        {
            /** @var list<float> */
            public array $times = [];

            public function __construct(private ClientInterface $api) {}

            protected function client(string $apiKey, float $timeout): Client
            {
                $this->times[] = $timeout;

                return new Client(apiKey: $apiKey, requestOptions: ['transporter' => $this->api, 'maxRetries' => 0]);
            }
        };
        $read = fn (int $timeout) => $reader->read('sk-ant-teste', 'claude-haiku-5-5', 's', '%PDF-1.4', 'i', ['type' => 'object', 'additionalProperties' => false], $timeout);

        $this->assertSame(['signers' => []], $read(60)['data']);
        $this->assertSame(2, $api->requests);
        $this->assertLessThanOrEqual(59, $reader->times[1], 'só o tempo que sobrou');

        // Sem tempo para ler de novo, a falha volta na hora.
        $this->expectException(AiReadingFailed::class);
        try {
            $read(10);
        } finally {
            $this->assertSame(3, $api->requests);
        }
    }

    public function test_a_reading_the_queue_dropped_frees_the_screen_with_the_reason(): void
    {
        $this->enableAi();
        config(['queue.default' => 'database']);
        $env = $this->draftWithDocument(User::factory()->create());
        $this->postJson(route('envelopes.ai.start', $env))->assertOk()->assertJsonPath('ai.status', 'reading');

        // O processo parou no meio da única tentativa, e o job volta à fila.
        DB::table('jobs')->update(['attempts' => 1]);
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame([], $this->calls);
        $this->assertSame(['failed', 'A fila parou antes de a leitura terminar.'], [AiReading::sole()->status, AiReading::sole()->error]);
        $this->getJson(route('envelopes.ai.status', $env))->assertJsonPath('ai.status', 'failed')->assertJsonPath('ai.error', 'Não consegui ler os destinatários deste documento. Preencha abaixo.');
    }

    public function test_everyone_who_fits_the_envelope_comes_and_the_rest_is_counted(): void
    {
        $this->enableAi();
        $this->answer['signers'] = array_map(fn ($i) => ['name' => "Pessoa {$i}", 'email' => "p{$i}@teste.test", 'reason' => 'Parte'] + $this->answer['signers'][2], range(1, 53));
        $this->answer['signers'][0] = ['name' => str_repeat('á', 160), 'roles' => ['other'], 'role_label' => str_repeat('b', 80)] + $this->answer['signers'][0];
        $this->answer['signers'][1]['name'] = str_repeat('c', 150);
        $env = $this->draftWithDocument(User::factory()->create());

        $ai = $this->postJson(route('envelopes.ai.start', $env))->assertOk()->json('ai');

        $this->assertCount(50, $ai['recipients']);
        $this->assertSame(3, $ai['omitted']);
        $this->assertSame([str_repeat('á', 149).'…', str_repeat('b', 59).'…'], [$ai['recipients'][0]['name'], $ai['recipients'][0]['role_label']]);
        $this->assertSame(str_repeat('c', 150), $ai['recipients'][1]['name']);
        // Como a tela salva: nenhum texto passa dos limites de Preparar.
        $this->put(route('envelopes.update', $env), ['recipients' => array_map(fn ($r) => ['type' => 'signer', 'name' => $r['name'], 'email' => $r['email'], 'sign_as' => $r['roles'], 'sign_as_label' => $r['role_label'], 'auth_methods' => ['link']], $ai['recipients'])])->assertSessionHasNoErrors();
        $this->assertSame(50, $env->recipients()->count());
    }

    /** O Superadmin, o site e a conta usam o nome que está em Preparar (o Enviar com IA saiu em 12/12/2026). */
    public function test_the_option_has_the_same_name_everywhere(): void
    {
        DB::table('features')->where('key', 'envelopes.ai_recipients')->update(['name' => 'Envio com IA']);
        (require database_path('migrations/2026_12_23_900020_rename_ai_feature.php'))->up();
        $name = 'Preencher com IA';
        $this->assertSame($name, DB::table('features')->where('key', 'envelopes.ai_recipients')->value('name'));
        $this->assertSame($name, collect(FeatureManager::CATALOG)->firstWhere('key', 'envelopes.ai_recipients')['name']);
        $this->assertSame($name, collect(config('plans.included.highlights'))->firstWhere('feature', 'envelopes.ai_recipients')['label']);
        foreach (['Settings/Account.vue', 'Superadmin/Integrations.vue', 'Envelopes/Prepare.vue', 'Home.vue'] as $page) {
            $this->assertDoesNotMatchRegularExpression('/(Enviar|Envio) com IA/i', (string) file_get_contents(resource_path('js/Pages/'.$page)), $page);
        }
    }
}
