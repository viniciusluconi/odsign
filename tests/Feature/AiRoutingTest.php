<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiRouting;
use App\Services\Ai\AnthropicService;
use App\Services\Ai\CodexAccount;
use App\Services\Ai\OpenAiService;
use Tests\TestCase;

class AiRoutingTest extends TestCase
{
    public function test_validates_and_preserves_independent_model_choices(): void
    {
        $user = User::factory()->superadmin()->create();
        $this->actingAs($user);
        $reviews = ['connection' => 'codex', 'model' => OpenAiService::MODELS[1]];
        $support = ['connection' => 'anthropic_api', 'model' => 'claude-sonnet-5-5'];
        $url = route('superadmin.reviews.settings');
        $this->put($url, compact('reviews', 'support'))->assertSessionHas('success');
        $this->assertSame('claude-sonnet-5-5', AiRouting::support()->model());
        $this->assertInstanceOf(AnthropicService::class, AiRouting::support());
        $provider = AiRouting::resolve(AiRouting::saved()['reviews'], $user->id, app(AiProvider::class));
        $this->assertInstanceOf(CodexAccount::class, $provider);
        $this->assertSame(OpenAiService::MODELS[1], $provider->model());
        $this->put($url, ['reviews' => $reviews, 'support' => $reviews])->assertSessionHasErrors('support.connection');
        $this->put($url, ['reviews' => $reviews, 'support' => ['connection' => 'openai_api', 'model' => $support['model']]])->assertSessionHasErrors('support.model');
        $this->assertSame($support, AiRouting::saved()['support']);
        $this->get(route('superadmin.reviews.index', ['tab' => 'configuracoes']))->assertInertia(fn ($p) => $p->where('tab', 'configuracoes')->where('aiSettings.reviews.connection', 'codex'));
    }
}
