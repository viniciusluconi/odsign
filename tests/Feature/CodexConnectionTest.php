<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Services\Ai\CodexAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class CodexConnectionTest extends TestCase
{
    public function test_device_login_is_personal_and_invokes_only_the_local_codex(): void
    {
        $binary = tempnam(sys_get_temp_dir(), 'odsign-test-codex-');
        file_put_contents($binary, <<<'STUB'
#!/usr/bin/env php
<?php
function emit(array $v): void { echo json_encode($v)."\n"; flush(); }
while ($line = fgets(STDIN)) {
    $req = json_decode($line, true);
    if (! isset($req['id'])) continue;
    $method = $req['method'];
    $result = match ($method) {
        'account/login/start' => ['type' => 'chatgptDeviceCode', 'verificationUrl' => 'https://auth.openai.com/codex/device', 'loginId' => 'fake-login', 'userCode' => 'EXAMPLE'],
        'account/read' => ['account' => ['type' => 'chatgpt']],
        'thread/start' => $req['params']['environments'] === [] ? ['thread' => ['id' => 'thread']] : exit(2),
        default => [],
    };
    emit(['id' => $req['id'], 'result' => $result]);
    if ($method === 'account/login/start') emit(['method' => 'account/login/completed', 'params' => ['loginId' => 'fake-login', 'success' => true]]);
    if ($method === 'turn/start') {
        emit(['method' => 'item/completed', 'params' => ['item' => ['type' => 'agentMessage', 'text' => 'OK']]]);
        emit(['method' => 'turn/completed', 'params' => ['turn' => ['status' => 'completed']]]);
    }
}
STUB);
        chmod($binary, 0700);
        config(['hosting.codex' => $binary]);
        Process::fake();
        $owner = User::factory()->superadmin()->create();
        $other = User::factory()->superadmin()->create();
        try {
            $this->actingAs($owner)->postJson(route('superadmin.integrations.codex.connect'))->assertOk()->assertJsonPath('status', 'starting');
            $attempt = json_decode(Crypt::decryptString(Cache::get('odsign-codex-'.$owner->id)), true)['attempt'];
            $this->artisan('odsign:codex-login', ['user' => $owner->id, 'attempt' => $attempt])->assertSuccessful();
            $this->getJson(route('superadmin.integrations.codex.status'))->assertJsonPath('connected', true)->assertJsonPath('code', null);
            $this->assertInstanceOf(CodexAccount::class, CodexAccount::forOperator($owner->id));
            $this->assertNotInstanceOf(CodexAccount::class, app(AiProvider::class));
            $this->postJson(route('superadmin.integrations.codex.test'))->assertOk();
            $this->actingAs($other)->getJson(route('superadmin.integrations.codex.status'))->assertJsonPath('connected', false);
            $this->deleteJson(route('superadmin.integrations.codex.disconnect'))->assertOk();
            $this->assertNotNull(Integration::where('type', 'codex_personal_'.$owner->id)->first());
            $this->actingAs($owner)->deleteJson(route('superadmin.integrations.codex.disconnect'))->assertJsonPath('connected', false);
        } finally {
            unlink($binary);
        }
    }
}
