<?php

namespace Tests\Concerns;

use App\Models\Integration;
use App\Models\User;
use App\Services\Support\AtendeIdentity;
use App\Services\Support\SupportAtende;

/** Chama as ferramentas do atendimento como o servidor do Libredesk, com a pessoa identificada pelo login do app. */
trait CallsAtendeTools
{
    protected function atendeOn(): void
    {
        Integration::updateOrCreate(['type' => SupportAtende::TYPE], ['active' => true, 'credentials' => ['token_hash' => hash('sha256', 'token'), 'envelopes_from' => '2020-01-01']]);
    }

    /** Mensagem da pessoa que o assistente está respondendo. */
    protected int $message = 1;

    /** @param  array<string, mixed>  $args */
    protected function ask(User $user, string $tool, array $args = [], string $conversation = 'conversa-1'): array
    {
        auth()->logout();
        $response = $this->withToken('token')->withHeaders([
            'X-Libredesk-Contact-Id' => (string) (1000 + $user->id), 'X-Libredesk-Contact-Type' => 'contact',
            'X-Libredesk-Contact-External-Id' => AtendeIdentity::externalIdFor($user), 'X-Libredesk-Conversation-UUID' => $conversation,
            'X-Libredesk-Message-UUID' => 'mensagem-'.$this->message,
        ])->postJson('/api/atende/ferramentas/'.$tool, $args)->assertOk()->json();
        $this->withoutToken()->flushHeaders();

        return $response;
    }

    /** @param  array<string, mixed>  $args */
    protected function does(User $user, string $tool, array $args = []): array
    {
        $response = $this->ask($user, $tool, $args);
        $this->assertTrue($response['ok'], $response['erro'] ?? '');

        return $response['resultado'];
    }

    /** @param  array<string, mixed>  $args */
    protected function refuses(User $user, string $tool, array $args, string $why): void
    {
        $response = $this->ask($user, $tool, $args);
        $this->assertFalse($response['ok'], json_encode($response, JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertStringContainsString($why, $response['erro']);
    }

    /**
     * A prévia, que não faz nada, e depois a confirmação.
     *
     * @param  array<string, mixed>  $args
     * @param  \Closure(array<string, mixed>): void|null  $before  confere que a prévia não mudou nada
     */
    protected function confirms(User $user, string $tool, array $args = [], ?\Closure $before = null): array
    {
        $preview = $this->does($user, $tool, $args);
        $this->assertArrayHasKey('previa', $preview, json_encode($preview, JSON_UNESCAPED_UNICODE) ?: '');
        $this->refuses($user, 'odsign_confirmar', [], 'ainda não respondeu');
        $before && $before($preview['previa']);
        $this->message++;

        return $this->does($user, 'odsign_confirmar');
    }
}
