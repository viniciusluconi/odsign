<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use Tests\TestCase;

/** Ajuda da barra superior: a central e o chat com a equipe (Chatwoot), que só aparece configurado. */
class SupportChatTest extends TestCase
{
    protected function chatwoot(array $credentials, bool $active = true): void
    {
        Integration::updateOrCreate(['type' => 'chatwoot'], ['active' => $active, 'credentials' => $credentials + ['url' => 'https://atendimento.exemplo.com.br/']]);
    }

    public function test_the_chat_needs_the_integration_on_and_the_widget_code(): void
    {
        config(['site.docs_domain' => 'ajuda.odsign.com.br']);
        $this->actingAs(User::factory()->create());
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('help.url', 'https://ajuda.odsign.com.br')->where('help.chat', null));
        $this->chatwoot([]);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('help.chat', null));
        $this->chatwoot(['widget_code' => 'abc123'], false);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('help.chat', null));
        $this->chatwoot(['widget_code' => 'abc123']);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('help.chat', ['url' => 'https://atendimento.exemplo.com.br', 'code' => 'abc123', 'user' => null]));
    }

    public function test_the_person_is_identified_only_with_the_signed_identifier(): void
    {
        $user = User::factory()->create();
        $this->chatwoot(['widget_code' => 'abc123', 'identity_key' => 'chave-da-caixa']);
        $res = $this->actingAs($user)->get(route('home'));
        $res->assertInertia(fn ($p) => $p->where('help.chat.user', [
            'id' => 'odsign-'.$user->id, 'hash' => hash_hmac('sha256', 'odsign-'.$user->id, 'chave-da-caixa'), 'name' => $user->name, 'email' => $user->email,
        ]));
        $this->assertStringNotContainsString('chave-da-caixa', $res->getContent());
    }

    public function test_there_is_no_chat_signed_out_or_while_acting_as_someone(): void
    {
        $this->chatwoot(['widget_code' => 'abc123', 'identity_key' => 'chave-da-caixa']);
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('help', null));
        $admin = User::factory()->create(['is_superadmin' => true]);
        $this->actingAs(User::factory()->create())->withSession(['impersonator_id' => $admin->id, 'impersonation_started_at' => now()->timestamp])
            ->get(route('home'))->assertInertia(fn ($p) => $p->where('help.chat', null));
    }
}
