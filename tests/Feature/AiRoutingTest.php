<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiRouting;
use App\Services\Ai\AnthropicService;
use App\Services\Ai\CodexAccount;
use App\Services\Ai\OpenAiService;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiRoutingTest extends TestCase
{
    public function test_validates_and_preserves_independent_model_choices(): void
    {
        $user = User::factory()->superadmin()->create();
        $this->actingAs($user);
        $reviews = ['connection' => 'codex', 'model' => OpenAiService::MODELS[1], 'effort' => 'low'];
        $support = ['connection' => 'anthropic_api', 'model' => 'claude-sonnet-5-5'];
        $url = route('superadmin.reviews.settings');
        $this->put($url, compact('reviews', 'support'))->assertSessionHas('success');
        $this->assertSame('claude-sonnet-5-5', AiRouting::support()->model());
        $this->assertInstanceOf(AnthropicService::class, AiRouting::support());
        $provider = AiRouting::resolve(AiRouting::saved()['reviews'], $user->id, app(AiProvider::class));
        $this->assertInstanceOf(CodexAccount::class, $provider);
        $this->assertSame(OpenAiService::MODELS[1], $provider->model());
        $this->assertSame('low', $provider->effort());
        $this->put($url, ['reviews' => $reviews, 'support' => $reviews])->assertSessionHasErrors('support.connection');
        $this->put($url, ['reviews' => $reviews, 'support' => ['connection' => 'openai_api', 'model' => $support['model']]])->assertSessionHasErrors('support.model');
        $this->assertSame($support, AiRouting::saved()['support']);
        $this->get(route('superadmin.reviews.index', ['tab' => 'configuracoes']))->assertInertia(fn ($p) => $p->where('tab', 'configuracoes')->where('aiSettings.reviews.connection', 'codex'));
    }

    public function test_review_effort_is_validated_per_connection_and_reaches_the_provider(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $url = route('superadmin.reviews.settings');
        $support = ['connection' => 'anthropic_api', 'model' => 'claude-sonnet-5-5'];
        $this->get(route('superadmin.reviews.index', ['tab' => 'configuracoes']))->assertInertia(fn ($p) => $p->where('aiSettings.reviews.effort', 'high')->where('effortCatalog.anthropic.max', 'Máximo (mais lento e caro)')->missing('effortCatalog.openai.max'));
        $this->put($url, ['reviews' => ['connection' => 'codex', 'model' => OpenAiService::MODELS[0], 'effort' => 'max'], 'support' => $support])->assertSessionHasErrors('reviews.effort');
        $this->put($url, ['reviews' => ['connection' => 'claude', 'model' => 'claude-opus-5-5'], 'support' => $support])->assertSessionHas('success');
        $this->assertArrayNotHasKey('effort', AiRouting::saved()['reviews']);
        $this->put($url, ['reviews' => ['connection' => 'anthropic_api', 'model' => 'claude-opus-5-5', 'effort' => 'high'], 'support' => $support + ['effort' => 'max']])->assertSessionHasErrors('support');
        $this->put($url, ['reviews' => ['connection' => 'claude', 'model' => 'claude-opus-5-5', 'effort' => 'max'], 'support' => $support])->assertSessionHas('success');
        $provider = AiRouting::resolve(AiRouting::saved()['reviews'], null, app(AiProvider::class));
        $this->assertInstanceOf(AnthropicService::class, $provider);
        $this->assertSame('max', $provider->effort());
        $this->assertSame('subscription', $provider->mode());
        // Pedido de antes da opção (sem esforço): o da integração.
        $this->assertSame(AnthropicService::DEFAULT_EFFORT, AiRouting::resolve(['connection' => 'anthropic_api', 'model' => 'claude-opus-5-5'], null, app(AiProvider::class))->effort());
    }

    public function test_git_and_release_actions_follow_the_selected_connection_instead_of_the_codex_account(): void
    {
        $user = User::factory()->superadmin()->create();
        $this->actingAs($user);
        // A assinatura Codex de quem pede está conectada, mas a escolhida é a do Claude Code.
        Integration::create(['type' => 'codex_personal_'.$user->id, 'credentials' => ['attempt' => (string) Str::uuid()]]);
        config(['services.anthropic.mode' => 'api', 'services.anthropic.oauth_token' => null, 'services.anthropic.key' => null]);
        $support = ['connection' => 'anthropic_api', 'model' => 'claude-sonnet-5-5'];
        $this->put(route('superadmin.reviews.settings'), ['reviews' => ['connection' => 'claude', 'model' => 'claude-sonnet-5-5', 'effort' => 'max'], 'support' => $support])->assertSessionHas('success');

        $provider = AiRouting::operator($user->id);
        $this->assertInstanceOf(AnthropicService::class, $provider);
        $this->assertSame('subscription', $provider->mode());
        $this->assertSame('claude-sonnet-5-5', $provider->model());
        // O esforço escolhido é das revisões; commit, push e textos da versão seguem com o da integração.
        $this->assertSame(AnthropicService::DEFAULT_EFFORT, $provider->effort());
        $this->getJson(route('superadmin.system.git'))->assertJsonPath('ai', false);
        config(['services.anthropic.oauth_token' => 'sk-ant-oat-test']);
        $this->getJson(route('superadmin.system.git'))->assertJsonPath('ai', true);

        // Com o Codex escolhido, a assinatura de quem pede, no modelo escolhido.
        $this->put(route('superadmin.reviews.settings'), ['reviews' => ['connection' => 'codex', 'model' => OpenAiService::MODELS[1], 'effort' => 'low'], 'support' => $support])->assertSessionHas('success');
        $codex = AiRouting::operator($user->id);
        $this->assertInstanceOf(CodexAccount::class, $codex);
        $this->assertSame(OpenAiService::MODELS[1], $codex->model());
    }
}
