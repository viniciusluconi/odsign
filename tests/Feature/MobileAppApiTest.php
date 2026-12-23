<?php

namespace Tests\Feature;

use App\Http\Controllers\Mobile\AccountController;
use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotification;
use App\Services\Auth\AppLogins;
use App\Services\EnvelopeService;
use App\Services\Notifications\NotificationCenter;
use App\Services\Push\ApnsClient;
use App\Services\Push\FcmClient;
use App\Support\Dates;
use App\Support\LegalInfo;
use App\Support\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * API do app do celular (docs/modulos/app-ios.md e app-android.md): login, envelopes (enviar sem campos, listas,
 * detalhes, assinar agora, reenviar, anular), central de notificações só com os avisos de envelopes, push pela Apple e
 * pelo Firebase (Android) e os arquivos dos Universal Links e dos App Links.
 */
class MobileAppApiTest extends TestCase
{
    /** Token do aparelho, como o login do app cria. */
    protected function device(User $user, array $attributes = []): string
    {
        [$token, $plain] = ApiToken::issue($user, 'App do celular (iPhone)', 'device');
        UserDevice::create(['user_id' => $user->id, 'api_token_id' => $token->id, 'name' => 'iPhone'] + $attributes);

        return $plain;
    }

    protected function as(string $token): static
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    public function test_without_the_login_address_the_app_login_happens_on_the_app_itself(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $verifier = Str::random(64);
        $this->get('/app/entrar?method=S256&challenge='.AppLogins::challengeFor($verifier))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertInertia(fn ($p) => $p->where('google', false)->where('signup', false));

        $callback = (string) $this->post(route('login'), ['email' => $user->email, 'password' => '123456'])->assertRedirect()->headers->get('Location');
        $this->assertGuest();
        $this->assertStringStartsWith(AppLogins::CALLBACK.'?code=', $callback);
        parse_str((string) parse_url($callback, PHP_URL_QUERY), $q);

        $token = $this->postJson('/api/app/sessions', ['code' => $q['code'], 'code_verifier' => $verifier])->assertCreated()->json('token');
        $this->as($token)->deleteJson('/api/app/sessions/current')->assertNoContent();
        $this->as($token)->getJson('/api/app/me')->assertUnauthorized();
        $this->assertSame(0, UserDevice::count());
    }

    public function test_sender_sends_follows_and_manages_an_envelope_from_the_app(): void
    {
        $sender = User::factory()->create(['name' => 'Carla Dias']);
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id, 'name' => 'Bruno Lima', 'email' => 'bruno@empresa.test']);
        $token = $this->device($sender);

        // Envio pelo WhatsApp sem o celular: nada é criado.
        $this->as($token)->post('/api/app/envelopes', ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana', 'channel' => 'whatsapp']]])
            ->assertStatus(422)->assertJsonValidationErrors(['recipients.0.phone']);
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());

        $created = $this->as($token)->post('/api/app/envelopes', [
            'subject' => 'Contrato de locação',
            'message' => 'Segue o contrato para assinatura.',
            'signing_order' => '1',
            'files' => [$this->fixturePdf()],
            'recipients' => [
                ['name' => 'Bruno Lima', 'email' => 'bruno@empresa.test', 'channel' => 'email', 'auth_method' => 'link'],
                ['name' => 'Ana Souza', 'email' => 'ana@externo.test', 'channel' => 'email', 'auth_method' => 'email', 'require_tax_id' => '1'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.permissions.manage', true)
            ->assertJsonPath('data.permissions.void', true)
            ->assertJsonPath('data.permissions.sign', false)
            ->assertJsonPath('data.files', ['original'])
            ->assertJsonPath('data.recipients.1.auth_method', 'email')
            ->assertJsonPath('data.recipients.1.require_tax_id', true)
            ->assertJsonPath('data.documents.0.url', null);
        $id = $created->json('data.id');
        $documentId = $created->json('data.documents.0.id');

        $this->as($token)->getJson('/api/app/envelopes?filter=waiting')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.total', 1);
        $this->as($token)->getJson('/api/app/envelopes?q='.urlencode('locação'))->assertJsonPath('meta.total', 1);
        $this->as($token)->getJson('/api/app/envelopes?q=inexistente')->assertJsonPath('meta.total', 0);
        $this->as($token)->getJson('/api/app/home')->assertOk()->assertJsonPath('data.overview.waiting', 1)->assertJsonPath('data.overview.action', 0);
        $pdf = $this->as($token)->get("/api/app/envelopes/{$id}/documents/{$documentId}")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->as($token)->getJson("/api/app/envelopes/{$id}/audit-events")->assertOk()->assertJsonPath('data.0.action', fn ($a) => is_string($a));

        // O colega é o primeiro a assinar: o envelope aparece para ele em "Para você assinar".
        $bruno = $this->device($colleague);
        $this->as($bruno)->getJson('/api/app/home')->assertJsonPath('data.overview.action', 1)->assertJsonPath('data.tasks.0.waiting_for', 'me');
        $this->as($bruno)->getJson('/api/app/envelopes?filter=action')->assertJsonPath('meta.total', 1);
        $this->as($bruno)->getJson("/api/app/envelopes/{$id}")->assertOk()->assertJsonPath('data.permissions.manage', false)->assertJsonPath('data.permissions.sign', true);
        $this->as($bruno)->getJson("/api/app/envelopes/{$id}/audit-events")->assertForbidden();
        $url = $this->as($bruno)->postJson("/api/app/envelopes/{$id}/sign")->assertOk()->json('data.url');
        $this->assertStringContainsString('/assinar/', $url);
        $this->as($bruno)->postJson("/api/app/envelopes/{$id}/void", ['reason' => 'Não'])->assertForbidden();

        $this->as($token)->postJson("/api/app/envelopes/{$id}/sign")->assertNotFound();
        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->as($token)->postJson("/api/app/envelopes/{$id}/resend")->assertOk()->assertJsonPath('data.status', 'sent');
        $this->as($token)->postJson("/api/app/envelopes/{$id}/void", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->as($token)->postJson("/api/app/envelopes/{$id}/void", ['reason' => 'Valor errado'])->assertOk()->assertJsonPath('data.status', 'voided')->assertJsonPath('data.permissions.void', false);
        $this->as($token)->getJson("/api/app/envelopes/{$id}/files/signed")->assertNotFound();
    }

    /** A resposta que se perdeu no caminho: a nova tentativa, com a mesma chave, recebe o envelope que já saiu. */
    public function test_trying_the_same_send_again_never_sends_another_envelope(): void
    {
        Mail::fake();
        $sender = User::factory()->create();
        $token = $this->device($sender);
        $envelopes = fn (): int => Envelope::withoutGlobalScopes()->where('is_template', false)->count();
        $send = fn (?string $key, array $change = [], ?string $as = null) => $this->as($as ?? $token)->post('/api/app/envelopes', $change + [
            'subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana Souza', 'email' => 'ana@externo.test']],
        ], array_filter(['Idempotency-Key' => $key]));
        $key = (string) Str::uuid();

        // A tentativa recusada não conta: corrigida, ela sai.
        $send($key, ['recipients' => [['name' => 'Ana Souza', 'channel' => 'sms']]])->assertStatus(422);
        $first = $send($key)->assertCreated();
        $again = $send($key)->assertOk();
        $this->assertSame($first->json('data'), $again->json('data'));
        $this->assertSame(1, $envelopes());
        Mail::assertQueuedCount(1);

        // Outra chave é outro envio, a mesma chave de outra pessoa também, e o app antigo, sem chave, segue como era.
        $send((string) Str::uuid())->assertCreated();
        $send($key, as: $this->device(User::factory()->create(['account_id' => $sender->account_id])))->assertCreated();
        $send(null)->assertCreated();
        $send(null)->assertCreated();
        $this->assertSame(5, $envelopes());

        // A primeira ainda em curso: a segunda espera, e não cria nada se ela não terminar.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $busy = (string) Str::uuid();
        Cache::lock('app-send:'.$sender->id.':'.hash('sha256', 'api/app/envelopes '.$busy).':lock', 300)->get();
        $send($busy)->assertStatus(409)->assertJsonPath('message', 'Este envio ainda está em andamento. Espere um pouco e confira em Envelopes.');
        $this->assertSame(5, $envelopes());
    }

    /** O servidor falha depois de gravar o envio e antes de responder: a nova tentativa recebe o que saiu. Se nada saiu, começa de novo. */
    public function test_a_failure_after_the_send_never_leads_to_another_envelope(): void
    {
        Mail::fake();
        $token = $this->device(User::factory()->create());
        $key = (string) Str::uuid();
        $send = fn () => $this->as($token)->post('/api/app/envelopes', [
            'subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Ana Souza', 'email' => 'ana@externo.test']],
        ], ['Idempotency-Key' => $key]);
        $fail = null;
        Envelope::updated(function (Envelope $e) use (&$fail) {
            if ($fail === 'antes' && $e->wasChanged('subject')) {
                throw new \RuntimeException('Falha de teste');
            }
        });
        AuditEvent::creating(function (AuditEvent $e) use (&$fail) {
            if ($fail === 'depois' && $e->action === 'sent') {
                throw new \RuntimeException('Falha de teste');
            }
        });

        $fail = 'antes';
        $send()->assertStatus(500);
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());
        $fail = 'depois';
        $send()->assertStatus(500);
        $envelope = Envelope::withoutGlobalScopes()->sole();
        $fail = null;
        $send()->assertOk()->assertJsonPath('data.id', $envelope->id);
        $this->assertSame(1, Envelope::withoutGlobalScopes()->count());
        // Quem ficou sem o convite é chamado pela rotina da hora cheia.
        $this->artisan('envelopes:process-schedules');
        Mail::assertQueuedCount(1);
    }

    public function test_using_a_template_twice_with_the_same_key_sends_one_envelope(): void
    {
        $sender = User::factory()->create();
        $token = $this->device($sender);
        $service = app(EnvelopeService::class);
        $this->actingAs($sender);
        Tenant::set($sender->account_id);
        $template = $service->createDraft($sender, template: true);
        $service->addDocument($template, $this->fixturePdf());
        Tenant::set(null);
        // O modelo não tem papéis: o `id` que vier com a pessoa não vale.
        $use = fn (string $key = 'b1c2d3e4-0000-4000-8000-000000000001') => $this->as($token)->postJson("/api/app/templates/{$template->id}/use", ['recipients' => [['id' => 7, 'name' => 'Ana Souza', 'email' => 'ana@externo.test']]], ['Idempotency-Key' => $key]);

        // Sem assunto no modelo, que o app não pergunta: vale o nome do documento ou, com nome próprio, o do modelo.
        $id = $use()->assertCreated()->assertJsonPath('data.subject', 'contrato')->json('data.id');
        $use()->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, Envelope::withoutGlobalScopes()->where('is_template', false)->count());

        Envelope::withoutGlobalScopes()->whereKey($template->id)->update(['template_name' => 'Contrato de locação']);
        $use('b1c2d3e4-0000-4000-8000-000000000002')->assertCreated()->assertJsonPath('data.subject', 'Contrato de locação');
    }

    public function test_the_app_lists_only_envelope_notices_with_the_envelope_to_open(): void
    {
        $user = User::factory()->create();
        $center = app(NotificationCenter::class);
        $envelopeId = (string) Str::uuid();
        $center->send($user, 'envelope.signed', ['envelope' => 'Contrato', 'actor' => 'Ana Souza', 'pending' => ['Bruno Lima']], 'envelope', $envelopeId);
        // Aviso do plano fala em contratar: fica só no site (regra 3.1.3(f) da App Store).
        $center->send($user, 'plan.limit_warning', ['used' => 8, 'limit' => 10, 'month' => '2026-11'], 'account', (string) $user->account_id);
        $token = $this->device($user);

        $this->as($token)->getJson('/api/app/notifications')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'envelope.signed')
            ->assertJsonPath('data.0.title', 'Ana Souza assinou “Contrato”')
            ->assertJsonPath('data.0.envelope_id', $envelopeId)
            ->assertJsonPath('summary', ['unseen' => 1, 'unread' => 1]);
        $this->as($token)->getJson('/api/app/me')->assertJsonPath('data.notifications', ['unseen' => 1, 'unread' => 1]);

        $this->as($token)->postJson('/api/app/notifications/seen')->assertJsonPath('data.unseen', 0);
        $this->assertSame(1, $center->summary($user)['unseen'], 'o aviso do plano continua aceso no sino do site');
        $this->as($token)->postJson('/api/app/notifications/update', ['action' => 'read', 'all' => true])->assertJsonPath('data.unread', 0);
        $this->assertSame(1, $center->summary($user)['unread']);
    }

    public function test_envelope_notices_reach_the_phone_through_apns_and_dead_tokens_are_dropped(): void
    {
        // Com a Apple já valendo como suboperadora, o push leva o texto do aviso (antes, só o tipo: teste abaixo).
        $this->travelTo(Carbon::parse(LegalInfo::APPLE_SUBPROCESSOR_FROM.' 00:00:00', Dates::tz()));
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);
        $public = openssl_pkey_get_details($key)['key'];
        config(['mobile.ios.team_id' => 'ABCDE12345', 'mobile.ios.bundle_id' => 'br.com.odsign.app', 'mobile.apns.key_id' => 'KEY1234567', 'mobile.apns.key' => str_replace("\n", '\n', $pem)]);
        $this->assertTrue(app(ApnsClient::class)->configured(), 'a chave colada com \n no .env vale');

        $user = User::factory()->create();
        $token = $this->device($user);
        $pushToken = str_repeat('ab', 32);
        $this->as($token)->putJson('/api/app/device', ['push_token' => strtoupper($pushToken), 'push_environment' => 'sandbox', 'app_version' => '1.0 (3)'])
            ->assertOk()->assertJsonPath('data.push_registered', true);
        Http::fake(['api.sandbox.push.apple.com/*' => Http::sequence()->push('', 200, ['apns-id' => 'A1'])->push(['reason' => 'Unregistered'], 410)]);

        $center = app(NotificationCenter::class);
        $envelopeId = (string) Str::uuid();
        $center->send($user, 'envelope.completed', ['envelope' => 'Contrato'], 'envelope', $envelopeId);
        Http::assertSent(function (HttpRequest $request) use ($public, $pushToken, $envelopeId) {
            [$header, $claims, $signature] = explode('.', substr((string) $request->header('authorization')[0], 7));
            $decode = fn (string $v) => base64_decode(strtr($v, '-_', '+/'));
            $verified = openssl_verify("{$header}.{$claims}", self::joseToDer($decode($signature)), $public, OPENSSL_ALGO_SHA256) === 1;

            return str_ends_with($request->url(), "/3/device/{$pushToken}")
                && $verified
                && json_decode($decode($header), true) === ['alg' => 'ES256', 'kid' => 'KEY1234567']
                && json_decode($decode($claims), true)['iss'] === 'ABCDE12345'
                && $request->header('apns-topic')[0] === 'br.com.odsign.app'
                && $request['aps']['alert']['title'] === '“Contrato” foi concluído'
                && $request['aps']['badge'] === 1
                && $request['envelope_id'] === $envelopeId;
        });

        // Informativo (abertura) não vai ao celular.
        $center->send($user, 'envelope.viewed', ['envelope' => 'Contrato', 'actor' => 'Ana Souza'], 'envelope', $envelopeId);
        Http::assertSentCount(1);

        // App apagado: a Apple responde Unregistered e o token sai do aparelho.
        $center->send($user, 'envelope.declined', ['envelope' => 'Outro', 'actor' => 'Ana Souza', 'reason' => 'Valor'], 'envelope', (string) Str::uuid());
        Http::assertSentCount(2);
        $this->assertNull(UserDevice::sole()->push_token);
        $this->assertNotNull(UserDevice::sole()->push_failed_at);
    }

    public function test_push_carries_only_the_notice_type_until_apple_is_a_subprocessor(): void
    {
        $this->travelTo(Carbon::parse(LegalInfo::APPLE_SUBPROCESSOR_FROM.' 00:00:00', Dates::tz())->subSecond());
        $this->assertFalse(LegalInfo::appleSubprocessor());
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);
        config(['mobile.ios.team_id' => 'ABCDE12345', 'mobile.ios.bundle_id' => 'br.com.odsign.app', 'mobile.apns.key_id' => 'KEY1234567', 'mobile.apns.key' => $pem]);
        $user = User::factory()->create();
        $token = $this->device($user);
        $this->as($token)->putJson('/api/app/device', ['push_token' => str_repeat('cd', 32), 'push_environment' => 'production'])->assertOk();
        Http::fake(['api.push.apple.com/*' => Http::response('', 200, ['apns-id' => 'A1'])]);

        $envelopeId = (string) Str::uuid();
        app(NotificationCenter::class)->send($user, 'envelope.signed', ['envelope' => 'Contrato Sigiloso', 'actor' => 'Ana Souza', 'pending' => ['Bruno Lima']], 'envelope', $envelopeId);
        Http::assertSent(fn (HttpRequest $request) => $request['aps']['alert'] === ['title' => 'Destinatário assinou', 'body' => 'Toque para ver no ODSign.']
            && $request['envelope_id'] === $envelopeId
            && ! str_contains($request->body(), 'Contrato Sigiloso') && ! str_contains($request->body(), 'Ana Souza'));
        Http::assertSentCount(1);

        // À meia-noite de Brasília do dia publicado, o texto completo passa a ir.
        $this->travelTo(Carbon::parse(LegalInfo::APPLE_SUBPROCESSOR_FROM.' 00:00:00', Dates::tz()));
        $this->assertTrue(LegalInfo::appleSubprocessor());
    }

    public function test_android_devices_get_the_push_through_firebase_with_only_the_notice_type(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $public = openssl_pkey_get_details($key)['key'];
        $account = ['type' => 'service_account', 'project_id' => 'odsign-app', 'client_email' => 'push@odsign-app.iam.gserviceaccount.com', 'private_key' => $pem];
        config(['mobile.fcm.service_account' => base64_encode(json_encode($account))]);
        $this->assertTrue(app(FcmClient::class)->configured(), 'o JSON da conta de serviço em base64 no .env vale');

        $user = User::factory()->create();
        $token = $this->device($user);
        $fcmToken = 'dXk9_Zt:APA91bH-'.str_repeat('Ab3', 40);
        $this->as($token)->putJson('/api/app/device', ['platform' => 'android', 'push_token' => $fcmToken, 'push_environment' => 'production', 'push_enabled' => true])
            ->assertOk()->assertJsonPath('data.push_registered', true);
        $this->assertSame('android', UserDevice::sole()->platform);
        $this->assertSame($fcmToken, UserDevice::sole()->push_token, 'o token do Firebase diferencia maiúsculas e minúsculas');
        $this->as($token)->putJson('/api/app/device', ['push_token' => 'tem espaço e é inválido '.str_repeat('x', 40)])->assertUnprocessable();

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.teste', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['name' => 'projects/odsign-app/messages/1'])
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404),
        ]);
        $center = app(NotificationCenter::class);
        $envelopeId = (string) Str::uuid();
        $center->send($user, 'envelope.signed', ['envelope' => 'Contrato Sigiloso', 'actor' => 'Ana Souza', 'pending' => ['Bruno Lima']], 'envelope', $envelopeId);

        Http::assertSent(function (HttpRequest $request) use ($public) {
            if (! str_starts_with($request->url(), FcmClient::TOKEN_URI)) {
                return false;
            }
            [$header, $claims, $signature] = explode('.', (string) $request['assertion']);
            $decode = fn (string $v) => base64_decode(strtr($v, '-_', '+/'));
            $payload = json_decode($decode($claims), true);

            return openssl_verify("{$header}.{$claims}", $decode($signature), $public, OPENSSL_ALGO_SHA256) === 1
                && $payload['iss'] === 'push@odsign-app.iam.gserviceaccount.com'
                && $payload['scope'] === FcmClient::SCOPE
                && $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer';
        });
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/odsign-app/messages:send'
            && $request->header('Authorization')[0] === 'Bearer ya29.teste'
            && $request['message']['token'] === $fcmToken
            && $request['message']['notification'] === ['title' => 'Destinatário assinou', 'body' => 'Toque para ver no ODSign.']
            && $request['message']['data']['envelope_id'] === $envelopeId
            && $request['message']['android']['notification']['channel_id'] === 'envelopes'
            && ! str_contains($request->body(), 'Contrato Sigiloso') && ! str_contains($request->body(), 'Ana Souza'));

        // App apagado: o Firebase responde UNREGISTERED e o token sai do aparelho.
        $center->send($user, 'envelope.declined', ['envelope' => 'Outro', 'actor' => 'Ana Souza', 'reason' => 'Valor'], 'envelope', (string) Str::uuid());
        $this->assertNull(UserDevice::sole()->push_token);
        $this->assertNotNull(UserDevice::sole()->push_failed_at);
        Http::assertSentCount(3);
    }

    public function test_without_firebase_credentials_nothing_goes_to_google(): void
    {
        config(['mobile.fcm.service_account' => '', 'mobile.fcm.service_account_path' => '']);
        $user = User::factory()->create();
        $token = $this->device($user, ['platform' => 'android']);
        $this->as($token)->putJson('/api/app/device', ['push_token' => 'cAbC:APA91b'.str_repeat('z', 40)])->assertOk();
        Http::fake();
        app(NotificationCenter::class)->send($user, 'envelope.completed', ['envelope' => 'Contrato'], 'envelope', (string) Str::uuid());
        Http::assertNothingSent();
    }

    public function test_a_refused_firebase_credential_does_not_stop_the_iphone_push(): void
    {
        $this->travelTo(Carbon::parse(LegalInfo::APPLE_SUBPROCESSOR_FROM.' 00:00:00', Dates::tz()));
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $p8);
        $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($rsa, $pem);
        config([
            'mobile.ios.team_id' => 'ABCDE12345', 'mobile.ios.bundle_id' => 'br.com.odsign.app', 'mobile.apns.key_id' => 'KEY1234567', 'mobile.apns.key' => $p8,
            'mobile.fcm.service_account' => json_encode(['project_id' => 'odsign-app', 'client_email' => 'push@odsign-app.iam.gserviceaccount.com', 'private_key' => $pem]),
        ]);
        $user = User::factory()->create();
        $this->as($this->device($user, ['platform' => 'android']))->putJson('/api/app/device', ['push_token' => 'aBc:APA91b'.str_repeat('q', 40)])->assertOk();
        $this->as($this->device($user))->putJson('/api/app/device', ['push_token' => str_repeat('ef', 32), 'push_environment' => 'production'])->assertOk();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400),
            'api.push.apple.com/*' => Http::response('', 200, ['apns-id' => 'A1']),
        ]);
        app(NotificationCenter::class)->send($user, 'envelope.completed', ['envelope' => 'Contrato'], 'envelope', (string) Str::uuid());
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'api.push.apple.com/3/device/'.str_repeat('ef', 32)));
        $this->assertNotNull(UserDevice::where('platform', 'android')->sole()->push_failed_at);
        $this->assertNotNull(UserDevice::where('platform', 'android')->sole()->push_token, 'falha da credencial não apaga o token do aparelho');
    }

    public function test_android_login_registers_an_android_device(): void
    {
        $user = User::factory()->create(['password' => '123456']);
        $verifier = Str::random(64);
        $this->get('/app/entrar?method=S256&aparelho=Pixel+de+Carla&challenge='.AppLogins::challengeFor($verifier));
        $callback = (string) $this->post(route('login'), ['email' => $user->email, 'password' => '123456'])->headers->get('Location');
        parse_str((string) parse_url($callback, PHP_URL_QUERY), $q);
        $this->postJson('/api/app/sessions', ['code' => $q['code'], 'code_verifier' => $verifier, 'device' => ['platform' => 'android', 'model' => 'Google Pixel 9', 'os_version' => '16', 'app_version' => '1.0.0 (1)']])
            ->assertCreated();
        $device = UserDevice::sole();
        $this->assertSame('android', $device->platform);
        $this->assertSame('Pixel de Carla', $device->name);
        $this->assertSame('Google Pixel 9', $device->model);
    }

    public function test_asset_links_let_the_android_app_open_the_envelope_addresses(): void
    {
        config(['mobile.android.cert_sha256' => '']);
        $this->get('/.well-known/assetlinks.json')->assertNotFound();

        $fingerprint = implode(':', str_split(strtoupper(hash('sha256', 'certificado')), 2));
        config(['mobile.android.package' => 'br.com.odsign.app', 'mobile.android.cert_sha256' => strtolower($fingerprint).', inválido']);
        $this->get('/.well-known/assetlinks.json')->assertOk()
            ->assertJsonPath('0.target.namespace', 'android_app')
            ->assertJsonPath('0.target.package_name', 'br.com.odsign.app')
            ->assertJsonPath('0.target.sha256_cert_fingerprints', [$fingerprint])
            ->assertJsonPath('0.relation.0', 'delegate_permission/common.handle_all_urls');
    }

    public function test_account_deletion_request_recent_recipients_and_no_plan_talk(): void
    {
        Mail::fake();
        $team = User::factory()->superadmin()->create(['account_id' => null]);
        $user = User::factory()->create(['name' => 'Carla Dias']);
        $token = $this->device($user);

        $me = $this->as($token)->getJson('/api/app/me')->assertOk()->json('data');
        $this->assertArrayNotHasKey('plan', $me['account'], 'o app não fala de plano');
        $this->assertStringNotContainsStringIgnoringCase('plano', json_encode($me['capabilities'], JSON_UNESCAPED_UNICODE));

        $this->as($token)->postJson('/api/app/account-deletion', ['reason' => 'Não uso mais.'])->assertOk()
            ->assertJsonPath('message', AccountController::DELETION_MESSAGE);
        $this->as($token)->postJson('/api/app/account-deletion')->assertOk();
        $this->assertSame(1, ActivityLog::where('action', 'account_deletion_requested')->where('target_id', $user->id)->count(), 'o mesmo pedido no mesmo dia');
        $this->assertSame(1, UserNotification::where('user_id', $team->id)->where('type', 'platform.account_deletion')->count());
        Mail::assertQueued(EnvelopeNotification::class, 1);

        $this->as($token)->post('/api/app/envelopes', ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [
            ['name' => 'Ana Souza', 'email' => 'ana@externo.test', 'channel' => 'email', 'auth_method' => 'email'],
            ['name' => 'Ana Souza', 'email' => 'ANA@externo.test', 'channel' => 'email', 'auth_method' => 'link'],
        ]])->assertCreated();
        $this->as($token)->getJson('/api/app/recipients')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Ana Souza')->assertJsonPath('data.0.channel', 'email');
    }

    public function test_universal_links_file_and_device_tokens_out_of_the_api_settings(): void
    {
        // Sem o Team ID (o .env da instalação pode ter o de verdade), o arquivo não existe.
        config(['mobile.ios.team_id' => '']);
        $this->get('/.well-known/apple-app-site-association')->assertNotFound();
        config(['mobile.ios.team_id' => 'ABCDE12345']);
        $this->get('/.well-known/apple-app-site-association')->assertOk()
            ->assertJsonPath('applinks.details.0.appIDs.0', 'ABCDE12345.br.com.odsign.app')
            ->assertJsonPath('webcredentials.apps.0', 'ABCDE12345.br.com.odsign.app');

        $user = User::factory()->create();
        $this->device($user);
        $this->actingAs($user)->get(route('settings.api'))->assertOk()->assertInertia(fn ($p) => $p->has('tokens', 0));
    }

    public function test_tokens_do_not_cross_and_a_suspended_account_keeps_the_phone_connected_but_blocked(): void
    {
        $user = User::factory()->create();
        $token = $this->device($user);
        [, $personal] = ApiToken::issue($user, 'Integração');
        $this->as($personal)->getJson('/api/app/me')->assertUnauthorized();
        $this->as($token)->getJson('/api/v1/envelopes')->assertUnauthorized();

        $user->account->update(['status' => 'suspended']);
        $this->as($token)->getJson('/api/app/me')->assertForbidden()->assertJsonPath('code', 'inactive');
        $this->as($personal)->getJson('/api/v1/envelopes')->assertUnauthorized();
        $this->assertSame(1, UserDevice::count(), 'o aparelho continua conectado para quando a conta voltar');
    }

    public function test_idle_device_tokens_are_pruned_and_personal_ones_stay(): void
    {
        $user = User::factory()->create();
        $this->device($user);
        [$personal] = ApiToken::issue($user, 'Integração');
        $this->travel(ApiToken::DEVICE_IDLE_DAYS + 1)->days();
        $fresh = $this->device($user);
        $this->artisan('model:prune', ['--model' => [ApiToken::class]])->assertSuccessful();
        $this->assertSame(2, ApiToken::count(), 'o aparelho parado saiu; o novo e o pessoal ficaram');
        $this->assertTrue(ApiToken::whereKey($personal->id)->exists());
        $this->assertSame(1, UserDevice::count());
        $this->as($fresh)->getJson('/api/app/me')->assertOk();
    }

    /** Assinatura do JWS (R || S) de volta para DER, para o openssl_verify. */
    protected static function joseToDer(string $jose): string
    {
        $int = function (string $v): string {
            $v = ltrim($v, "\x00");
            if ($v === '' || ord($v[0]) > 0x7F) {
                $v = "\x00".$v;
            }

            return "\x02".chr(strlen($v)).$v;
        };
        $body = $int(substr($jose, 0, 32)).$int(substr($jose, 32, 32));

        return "\x30".chr(strlen($body)).$body;
    }
}
