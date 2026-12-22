<?php

namespace Tests\Concerns;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Recipient;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Services\WhatsApp\PlainTexts;
use App\Services\WhatsApp\Qr\QrConnection;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Envelopes enviados e assinados como a tela faz, com a pessoa em qualquer canal e nada saindo de verdade. */
trait SendsEnvelopes
{
    /** WhatsApp por QR Code em uso (o da produção), com todas as ações ligadas e o WAHA de mentira. */
    protected function whatsappReady(): void
    {
        Sleep::fake();
        Integration::create(['type' => 'whatsapp_qr', 'active' => true, 'credentials' => [
            'api_url' => 'http://waha:3000', 'api_key' => 'chave', 'session' => 'odsign', 'webhook_secret' => 'segredo', 'min_interval' => 5, 'hourly_limit' => 1000, 'daily_limit' => 20000,
        ]]);
        app(QrConnection::class)->remember(['status' => 'WORKING', 'number' => '5511900001111', 'name' => 'ODSign']);
        foreach (PlainTexts::SUPPORTED as $key) {
            WhatsappAction::create(['action' => $key, 'active' => true, 'options' => $key === 'phone_verification' ? ['required' => false] : null]);
        }
        $n = 0;
        Http::fake([
            'waha:3000/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '123456@lid', 'pn' => '551187654321@c.us']),
            'waha:3000/api/sendText' => function () use (&$n) {
                $n++;

                return Http::response(['id' => "true_551187654321@c.us_MSG{$n}", 'ack' => 1], 201);
            },
            'waha:3000/api/*' => Http::response([], 201),
        ]);
    }

    /** @return Collection<int, string> textos que saíram pelo WhatsApp */
    protected function whatsappTexts(): Collection
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/sendText'))->map(fn (HttpRequest $r) => (string) $r['text'])->values();
    }

    /** Token do link /s/{token} de um texto do WhatsApp. */
    protected function tokenFromText(string $text): string
    {
        return preg_match('#/s/([A-Za-z0-9]{11})#', $text, $m) ? $m[1] : '';
    }

    protected function draft(User $sender, int $documents = 1, string $name = 'contrato.pdf'): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::where('sender_id', $sender->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        for ($i = 0; $i < $documents; $i++) {
            $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf($name)]])->assertOk();
        }

        return $env;
    }

    /** Destinatário novo como a tela Preparar manda (Prepare.vue › payload). */
    protected function person(string $name, ?string $email, ?string $phone = null, array $extra = []): array
    {
        return array_replace([
            'type' => 'signer', 'name' => $name, 'routing_order' => 1, 'channel' => $phone && ! $email ? 'whatsapp' : 'email',
            'email' => $email, 'phone' => $phone, 'auth_method' => 'link', 'auth_methods' => ['link'], 'require_tax_id' => false,
            'save_contact' => false, 'sign_as' => [], 'sign_as_label' => null, 'initials' => false, 'attachment_requests' => [],
            'whatsapp_auth' => false, 'sms_auth' => false,
        ], $extra);
    }

    /**
     * O que a tela Preparar manda de um envelope já gravado, sem a pessoa mexer em nada: o e-mail só com a forma de envio
     * E-mail e o celular só com WhatsApp ou SMS.
     *
     * @param  array<int, array<string, mixed>>  $changes  mudanças por id do destinatário
     */
    protected function screenPayload(Envelope $env, array $changes = []): array
    {
        return $env->recipients()->get()->map(function (Recipient $r) use ($changes) {
            $channel = $r->channel();
            $signs = $r->signs();

            return array_replace([
                'id' => $r->id, 'type' => $r->type, 'name' => $r->name, 'role_name' => $r->role_name, 'routing_order' => $r->routing_order,
                'channel' => $channel, 'email' => $channel === 'email' ? $r->email : null, 'phone' => $channel !== 'email' ? $r->phone : null,
                'auth_method' => $signs ? ($r->authMethods()[0] ?? null) : null, 'auth_methods' => $signs ? $r->authMethods() : null,
                'require_tax_id' => $signs ? (bool) $r->require_tax_id : null, 'contact_id' => null, 'save_contact' => false,
                'sign_as' => $r->signAs(), 'sign_as_label' => $r->sign_as_label, 'initials' => (bool) $r->initials, 'attachment_requests' => $r->attachment_requests ?? [],
                'whatsapp_auth' => false, 'sms_auth' => false,
            ], $changes[$r->id] ?? []);
        })->all();
    }

    /** Salvar e enviar de uma vez, como o botão Enviar para assinatura. */
    protected function sendFromScreen(Envelope $env, array $recipients, array $extra = []): TestResponse
    {
        return $this->put(route('envelopes.update', $env), array_replace([
            'subject' => 'Contrato de teste', 'message' => null, 'signing_order_enabled' => false, 'send' => true, 'recipients' => $recipients,
        ], $extra));
    }

    protected function sent(User $sender, array $recipients, array $extra = []): Envelope
    {
        $env = $this->draft($sender);
        $this->sendFromScreen($env, $recipients, $extra)->assertSessionHasNoErrors()->assertRedirect();

        return $env->fresh(['recipients', 'documents']);
    }

    /** @return Collection<int, EnvelopeNotification> e-mails na fila para um endereço, na ordem */
    protected function mailsTo(string $email): Collection
    {
        return Mail::queued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => collect($m->to)->contains(fn ($to) => strcasecmp($to['address'], $email) === 0))->values();
    }

    protected function tokenFrom(EnvelopeNotification $m): string
    {
        return Str::afterLast((string) $m->actionUrl, '/');
    }

    /** Situação que a página de assinatura mostra a quem abre o link, sem login. */
    protected function pageState(string $token): string
    {
        $user = auth()->user();
        auth()->logout();
        $res = $this->get(route('signing.show', $token));
        $state = $res->getStatusCode() === 200 ? (string) $res->viewData('page')['props']['state'] : (string) $res->getStatusCode();
        if ($user) {
            $this->actingAs($user);
        }

        return $state;
    }

    /** Abre a página de assinatura, sem login, e devolve o cabeçalho que ela manda em cada ação: a versão que está na tela. */
    protected function openPage(string $token): array
    {
        auth()->logout();

        return ['X-Signing-Version' => (string) $this->get(route('signing.show', $token))->assertOk()->viewData('page')['props']['version']];
    }

    /** Assina pela página pública, sem login. */
    protected function signAs(string $token): void
    {
        $user = auth()->user();
        $page = $this->openPage($token);
        $this->post(route('signing.consent', $token), [], $page);
        $this->post(route('signing.finish', $token), [], $page)->assertSessionHasNoErrors();
        if ($user) {
            $this->actingAs($user);
        }
    }
}
