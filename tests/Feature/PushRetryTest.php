<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Concerns\RunsTheQueue;
use Tests\TestCase;

/**
 * Push do celular com a Apple e o Google de mentira: a falha passageira se repete, e só no aparelho que não recebeu; a que não
 * muda tentando de novo, não. Nada disso segura ou derruba o resto da fila.
 */
class PushRetryTest extends TestCase
{
    use RunsTheQueue;

    protected User $user;

    /** @var array<string, int> aparelho (ou "google", o token de acesso) => quantos pedidos */
    protected array $calls = [];

    /** @var array<string, list<mixed>> as próximas respostas a cada um; sem nenhuma, o aviso chega */
    protected array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->freezeTime();
        $this->useQueue();
        openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $p8);
        openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]), $pem);
        config([
            'mobile.ios.team_id' => 'ABCDE12345', 'mobile.ios.bundle_id' => 'br.com.odsign.app', 'mobile.apns.key_id' => 'KEY1234567', 'mobile.apns.key' => $p8,
            'mobile.fcm.service_account' => json_encode(['project_id' => 'odsign-app', 'client_email' => 'push@odsign-app.iam.gserviceaccount.com', 'private_key' => $pem]),
        ]);
        Http::fake([
            'api.push.apple.com/3/device/*' => fn (HttpRequest $r) => $this->answer(substr(basename($r->url()), 0, 2), Http::response('', 200, ['apns-id' => 'A1'])),
            'oauth2.googleapis.com/*' => fn () => $this->answer('google', Http::response(['access_token' => 'ya29.'.Str::random(8), 'expires_in' => 3600])),
            'fcm.googleapis.com/*' => fn (HttpRequest $r) => $this->answer(substr((string) $r['message']['token'], 0, 2), Http::response(['name' => 'projects/odsign-app/messages/1'])),
        ]);
        $this->user = User::factory()->create();
    }

    protected function answer(string $who, mixed $ok): mixed
    {
        $this->calls[$who] = ($this->calls[$who] ?? 0) + 1;
        $this->answers[$who] ??= [];
        $next = array_shift($this->answers[$who]);

        return $next instanceof \Throwable ? throw $next : ($next ?? $ok);
    }

    protected function device(string $token, string $platform = 'ios'): UserDevice
    {
        [$api] = ApiToken::issue($this->user, "App ({$token})", 'device');

        return UserDevice::create(['user_id' => $this->user->id, 'api_token_id' => $api->id, 'platform' => $platform, 'name' => $token, 'push_token' => str_repeat($token, 32), 'push_environment' => 'production', 'push_enabled' => true]);
    }

    protected function notice(): UserNotification
    {
        app(NotificationCenter::class)->send($this->user, 'envelope.completed', ['envelope' => 'Contrato'], 'envelope', (string) Str::uuid());

        return UserNotification::latest('id')->first();
    }

    /** A fila anda pelos próximos minutos. */
    protected function workFor(int $minutes): void
    {
        for ($i = 0; $i <= $minutes; $i++) {
            $this->work();
            $this->travel(1)->minutes();
        }
    }

    public function test_passing_failure_is_tried_again_only_on_the_device_that_missed(): void
    {
        $this->device('aa');
        $this->device('bb');
        $this->device('cc', 'android');
        $this->device('dd', 'android');
        $off = fn () => new ConnectionException('cURL error 28: Operation timed out');
        $cases = [
            'Apple fora' => ['bb' => [Http::response(['reason' => 'ServiceUnavailable'], 503)]],
            'Apple sobrecarregada' => ['bb' => [Http::response(['reason' => 'TooManyRequests'], 429)]],
            'Apple sem conexão' => ['bb' => [$off()]],
            'token da Apple vencido' => ['bb' => [Http::response(['reason' => 'ExpiredProviderToken'], 403)]],
            'Google fora' => ['cc' => [Http::response(['error' => ['status' => 'UNAVAILABLE']], 503)]],
            'Google sem conexão' => ['cc' => [$off()]],
            'token do Google vencido' => ['cc' => [Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401)]],
        ];
        foreach ($cases as $case => $answers) {
            [$this->calls, $this->answers] = [[], $answers];
            $this->notice();
            $this->workFor(3);
            unset($this->calls['google']);
            $missed = array_key_first($answers);
            $this->assertEquals(array_replace(['aa' => 1, 'bb' => 1, 'cc' => 1, 'dd' => 1], [$missed => 2]), $this->calls, $case);
            $this->assertNull(UserDevice::where('name', $missed)->sole()->push_failed_at, $case);
        }

        // O Google fora na hora de dar o token de acesso: nenhum Android recebeu ainda.
        foreach ([$off(), Http::response('', 503)] as $answer) {
            cache()->flush();
            [$this->calls, $this->answers] = [[], ['google' => [$answer]]];
            $this->notice();
            $this->workFor(3);
            unset($this->calls['google']);
            $this->assertEquals(['aa' => 1, 'bb' => 1, 'cc' => 1, 'dd' => 1], $this->calls);
        }
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }

    /** O app foi apagado, ou a chave não vale mais: outra tentativa daria no mesmo. */
    public function test_refusal_is_not_tried_again(): void
    {
        $this->device('aa');
        $this->device('cc', 'android');
        Log::spy();
        $this->answers = ['aa' => [Http::response(['reason' => 'InvalidProviderToken'], 403)], 'google' => [Http::response(['error' => 'invalid_grant'], 400)]];
        $this->notice();
        $this->workFor(3);
        $this->assertSame(['aa' => 1, 'google' => 1], $this->calls);
        $this->assertSame([2, 2], [UserDevice::whereNotNull('push_token')->count(), UserDevice::whereNotNull('push_failed_at')->count()], 'o aparelho não tem culpa');
        Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message, array $context) => ! preg_match('/aaaa|cccc|PRIVATE KEY|bearer|ya29/i', $message.json_encode($context)));

        [$this->calls, $this->answers] = [[], ['aa' => [Http::response(['reason' => 'Unregistered'], 410)]]];
        $this->notice();
        $this->workFor(3);
        $this->assertSame(1, $this->calls['aa']);
        $this->assertNull(UserDevice::where('name', 'aa')->sole()->push_token);
    }

    /** A Apple fora por mais tempo que as tentativas: o aviso segue na central do app, e a fila não fica com nada para a equipe. */
    public function test_long_outage_ends_quietly(): void
    {
        $this->device('aa');
        $this->answers = ['aa' => array_fill(0, 9, Http::response(['reason' => 'ServiceUnavailable'], 503))];
        $notice = $this->notice();
        $this->workFor(10);
        $this->assertSame(['aa' => 3], $this->calls);
        $this->assertNull($notice->fresh()->read_at);
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);

        // Lido enquanto esperava a próxima tentativa: não toca mais no celular.
        [$this->calls, $this->answers] = [[], ['aa' => [Http::response(['reason' => 'ServiceUnavailable'], 503)]]];
        $notice = $this->notice();
        $this->work();
        $notice->update(['read_at' => now()]);
        $this->workFor(3);
        $this->assertSame(['aa' => 1], $this->calls);
    }

    /** Aviso posto na fila antes desta versão, num trabalho só para todos os aparelhos. */
    public function test_notice_queued_by_the_previous_version_reaches_every_device(): void
    {
        $this->device('aa');
        $this->device('cc', 'android');
        $notice = $this->notice();
        DB::table('jobs')->delete();
        SendPushNotification::dispatch($notice->id);
        $row = DB::table('jobs')->sole();
        $payload = json_decode($row->payload, true);
        $job = unserialize($payload['data']['command']);
        unset($job->deviceId);
        $payload['data']['command'] = serialize($job);
        DB::table('jobs')->where('id', $row->id)->update(['payload' => json_encode($payload)]);
        $this->work();
        $this->assertSame([1, 1], [$this->calls['aa'], $this->calls['cc']]);
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
    }
}
