<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\FeatureManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** Páginas de erro das telas em português (App\Support\ErrorPage), com a API mantendo o JSON. */
class ErrorPageTest extends TestCase
{
    use TestPlans;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
    }

    /** Uma ação da tela que falha com o código dado. */
    private function failingAction(int $status): string
    {
        Route::middleware('web')->post('/teste-de-falha', fn () => $status === 500 ? throw new RuntimeException('Falha interna') : abort($status));

        return '/teste-de-falha';
    }

    #[TestWith([409, 'Não foi possível concluir. Atualize a página e tente de novo.'])]
    #[TestWith([422, 'Não foi possível concluir. Atualize a página e tente de novo.'])]
    #[TestWith([419, 'Sua sessão expirou. Recarregue a página e tente de novo.'])]
    #[TestWith([429, 'Muitas tentativas. Aguarde um minuto e tente de novo.'])]
    #[TestWith([500, 'Não foi possível concluir agora por um erro interno. Tente de novo em alguns minutos.'])]
    #[TestWith([503, 'O ODSign está passando por uma atualização. Tente de novo em alguns minutos.'])]
    public function test_a_failed_action_goes_back_to_its_page_with_the_message(int $status, string $message): void
    {
        $url = $this->failingAction($status);
        $page = route('signing.show', str_repeat('x', 11));

        $this->from($page)->post($url, [], ['X-Inertia' => 'true'])->assertStatus(303)->assertRedirect($page)->assertSessionHas('error', $message);
        $this->postJson($url)->assertStatus($status)->assertJsonPath('message', $message);
    }

    /** O motivo que o app escreveu aparece como aviso, na tela em que a pessoa estava. */
    public function test_a_refused_action_says_why_on_its_own_page(): void
    {
        $user = User::factory()->create();
        $batch = EnvelopeBatch::withoutGlobalScopes()->forceCreate(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Contratos', 'status' => 'done', 'total' => 1, 'sent' => 1]);
        $page = route('batches.show', $batch);
        $this->actingAs($user)->from($page)->post(route('batches.cancel', $batch), [], ['X-Inertia' => 'true'])->assertRedirect($page)->assertSessionHas('error', 'Este envio já terminou.');
        $this->from(route('settings.users'))->delete(route('settings.users.destroy', $user), [], ['X-Inertia' => 'true'])->assertRedirect(route('settings.users'))->assertSessionHas('error', 'Você não pode excluir a si mesmo.');
        $this->postJson(route('batches.cancel', $batch))->assertStatus(422)->assertJsonPath('message', 'Este envio já terminou.');
    }

    public function test_a_page_outside_the_plan_says_which_plan_has_it(): void
    {
        $plans = $this->testPlans();
        $admin = User::factory()->create();
        $admin->account->update(['plan_id' => $plans['Starter']->id]);
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);

        $this->actingAs($admin)->get(route('reports.index'))->assertForbidden()->assertInertia(fn (Assert $p) => $p->component('Error')
            ->where('message', 'Relatórios fazem parte do plano Team. Veja em Configurações › Plano e cobrança.')->where('outsidePlan', true)->where('plansUrl', route('settings.plan')));
        // Quem não administra a conta não abre Plano e cobrança.
        $this->actingAs($sender)->get(route('reports.index'))->assertForbidden()->assertInertia(fn (Assert $p) => $p
            ->where('message', 'Relatórios fazem parte do plano Team. Fale com o administrador da conta.')->where('outsidePlan', true)->where('plansUrl', null));
        // Uma ação da tela volta para ela com a mesma frase.
        $this->actingAs($admin)->from(route('envelopes.index'))->post(route('envelopes.bulk'), [], ['X-Inertia' => 'true'])
            ->assertRedirect(route('envelopes.index'))->assertSessionHas('error', 'Ações em lote fazem parte do plano Business. Veja em Configurações › Plano e cobrança.');

        // Desligado para a conta: não é questão de plano.
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $admin->account_id, 'feature_key' => 'contacts', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->get(route('contacts.index'))->assertForbidden()->assertInertia(fn (Assert $p) => $p->where('message', 'Este recurso não está disponível para a sua conta.')->where('outsidePlan', false)->where('plansUrl', null));

        // As pastas estão em todos os planos: desligadas, a recusa também não fala de plano.
        FeatureOverride::create(['scope' => 'account', 'scope_id' => $admin->account_id, 'feature_key' => 'folders', 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $envelope = Envelope::create(['account_id' => $admin->account_id, 'sender_id' => $admin->id, 'subject' => 'Contrato', 'status' => 'created']);
        $this->putJson(route('envelopes.move', $envelope), ['folder_id' => 1])->assertForbidden()->assertJsonPath('message', 'Este recurso não está disponível para a sua conta.');
    }

    public function test_too_many_requests_while_signing_goes_back_to_the_signing_page(): void
    {
        RateLimiter::for('signing', fn () => Limit::perMinute(1));
        $page = route('signing.show', str_repeat('x', 11));
        $this->get($page)->assertNotFound();

        $this->from($page)->post(route('signing.finish', str_repeat('x', 11)), [], ['X-Inertia' => 'true'])
            ->assertRedirect($page)->assertSessionHas('error', 'Muitas tentativas. Aguarde um minuto e tente de novo.');
        // Abrir a página continua mostrando a página de erro, no endereço dela: Tentar de novo a abre depois.
        $this->get($page)->assertTooManyRequests()->assertInertia(fn (Assert $p) => $p->component('Error')->where('status', 429)->where('message', null));
    }

    /** Preparar com a sessão vencida: o login no lugar da tela perderia o que a pessoa digitou. As outras ações seguem levando a ele. */
    public function test_saving_an_envelope_with_an_expired_session_keeps_the_screen(): void
    {
        $envelope = '0199f3a2-0000-7000-8000-000000000000';

        $this->put(route('envelopes.update', $envelope), ['send' => true], ['X-Inertia' => 'true'])
            ->assertUnauthorized()->assertHeaderMissing('X-Inertia')->assertExactJson(['message' => 'Sua sessão expirou. Entre de novo para continuar.']);
        $this->post(route('envelopes.void', $envelope), [], ['X-Inertia' => 'true'])->assertRedirect(route('login'));
        $this->put(route('envelopes.update', $envelope), ['send' => true])->assertRedirect(route('login'));
    }

    public function test_an_action_address_opened_directly_shows_the_page_in_portuguese(): void
    {
        $this->get(route('signing.finish', str_repeat('x', 11)))
            ->assertMethodNotAllowed()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 405)->where('message', null));
    }

    public function test_screen_calls_never_show_internal_names(): void
    {
        Route::middleware('web')->get('/teste-de-registro/{plan}', fn (Plan $plan) => $plan->name);

        $this->getJson('/teste-de-registro/999')->assertNotFound()->assertExactJson(['message' => 'O que você procura não existe mais. Atualize a página.']);
    }

    public function test_invalid_signing_link_shows_the_error_page_in_portuguese(): void
    {
        $this->get(route('signing.show', str_repeat('x', 40)))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->where('message', 'Este link não vale mais ou está incompleto. Abra o convite mais recente que você recebeu ou peça ao remetente para enviar de novo.'));
    }

    public function test_unknown_page_shows_the_error_page_without_internal_names(): void
    {
        $this->get('/pagina-que-nao-existe-'.uniqid())
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->where('message', null));
    }

    public function test_api_keeps_the_json_error(): void
    {
        $this->getJson('/api/v1/nao-existe')->assertNotFound()->assertJsonStructure(['message']);
    }

    /** Avisos das telas (lib/http.ts mostra o message do JSON) e páginas: nunca as frases do Laravel em inglês. */
    public function test_framework_messages_reach_the_screens_in_portuguese(): void
    {
        $this->getJson(route('contacts.search'))->assertUnauthorized()->assertJsonPath('message', 'Sua sessão expirou. Entre de novo para continuar.');

        Route::middleware(['web', 'throttle:1,1'])->get('/uma-por-minuto', fn () => 'ok');
        $this->get('/uma-por-minuto')->assertOk();
        $this->getJson('/uma-por-minuto')->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('message', 'Muitas tentativas. Aguarde um minuto e tente de novo.');
        $this->get('/uma-por-minuto')->assertStatus(429)->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 429)->where('message', null));

        $this->actingAs(User::factory()->role('viewer')->create())->post(route('envelopes.store'))
            ->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('Error')->where('message', null));
    }

    public function test_validation_messages_are_in_portuguese(): void
    {
        $this->assertSame('Preencha o campo e-mail.', __('validation.required', ['attribute' => __('validation.attributes.email')]));
        $this->assertSame('pt_BR', app()->getLocale());
    }

    /** Pedido maior que o PHP aceita é recusado antes de a sessão abrir: sem onde guardar o aviso, vai a própria resposta, que a tela mostra. */
    public function test_a_request_refused_before_the_session_is_not_taken_for_success(): void
    {
        $this->actingAs(User::factory()->create());
        $this->call('POST', route('settings.signature.save'), [], [], [], ['CONTENT_LENGTH' => (string) (1024 ** 3), 'HTTP_X_INERTIA' => 'true', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_REFERER' => route('settings.signature')])
            ->assertStatus(413)->assertDontSee('<html', false)->assertSeeText('O envio passa de 30 MB.');
    }

    /** Durante a troca de versão, a página que já estava aberta mostra a resposta numa janela: a frase em português, e não "503 Service Unavailable". */
    public function test_an_action_during_maintenance_answers_in_portuguese(): void
    {
        $this->actingAs(User::factory()->create());
        $this->artisan('down', ['--retry' => 60]);
        try {
            $this->put('/configuracoes/perfil', [], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
                ->assertStatus(503)->assertHeader('Retry-After', '60')->assertDontSee('<html', false)
                ->assertSeeText('O ODSign está passando por uma atualização. Tente de novo em alguns minutos.');
        } finally {
            $this->artisan('up');
        }
    }
}
