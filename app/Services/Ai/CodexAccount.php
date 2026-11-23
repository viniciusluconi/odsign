<?php

namespace App\Services\Ai;

use App\Models\Integration;
use App\Support\Hosting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

final class CodexAccount implements AiProvider
{
    public function __construct(private int $userId, private array $settings = []) {}

    public static function forOperator(int $userId, ?string $model = null): AiProvider
    {
        $settings = array_replace(Integration::where('type', 'openai')->first()?->credentials ?? [], $model ? ['model' => $model] : []);
        $codex = new self($userId, $settings);
        if ($codex->configured()) {
            return $codex;
        }
        $grant = new ChatGptGrant($userId);

        return $grant->selected() ? new OpenAiService($settings, $grant) : app(AiProvider::class);
    }

    private function key(): string
    {
        return 'odsign-codex-'.$this->userId;
    }

    private function profile(): Integration
    {
        return Integration::firstOrNew(['type' => 'codex_personal_'.$this->userId]);
    }

    private function home(string $attempt): string
    {
        if (! Str::isUuid($attempt)) {
            throw new RuntimeException('Identificador da conexão inválido.');
        }

        return storage_path('codex-accounts/'.$this->userId.'/'.$attempt);
    }

    public function configured(): bool
    {
        return $this->profile()->exists;
    }

    public function supportConfigured(): bool
    {
        return false;
    }

    public function model(): string
    {
        return $this->settings['model'] ?? OpenAiService::MODELS[0];
    }

    public function effort(): string
    {
        return $this->settings['effort'] ?? 'medium';
    }

    private function pending(): array
    {
        $value = Cache::get($this->key());

        return $value ? json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private function remember(array $state): void
    {
        Cache::put($this->key(), Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), now()->addMinutes(16));
    }

    public function status(): array
    {
        $p = $this->pending();

        return ['connected' => $this->configured(), 'status' => $p['status'] ?? 'idle', 'code' => $p['code'] ?? null];
    }

    public function begin(): void
    {
        Cache::lock($this->key().':lock', 15)->block(5, function () {
            if (! CodexRpc::binary() || ! Hosting::canSpawn()) {
                throw new RuntimeException('O cliente Codex ainda não está instalado.');
            }
            if ($this->configured() || in_array($this->pending()['status'] ?? '', ['starting', 'waiting'], true)) {
                return;
            }
            $attempt = (string) Str::uuid();
            $this->remember(['attempt' => $attempt, 'status' => 'starting']);
            // Argumentos posicionais, sem credenciais no shell nem saída de autenticação em logs.
            $result = Process::path(base_path())->run(['sh', '-c', 'nohup "$@" </dev/null >/dev/null 2>&1 &', 'odsign', Hosting::php(), 'artisan', 'odsign:codex-login', (string) $this->userId, $attempt]);
            if (! $result->successful()) {
                Cache::forget($this->key());
                throw new RuntimeException('Não foi possível iniciar a conexão.');
            }
        });
    }

    public function login(string $attempt): void
    {
        $home = $this->home($attempt);
        $current = fn () => ($this->pending()['attempt'] ?? null) === $attempt;
        if (! $current()) {
            return;
        }
        $keep = false;
        try {
            File::ensureDirectoryExists($home, 0700);
            $rpc = new CodexRpc($home, time() + 900);
            $login = $rpc->call('account/login/start', ['type' => 'chatgptDeviceCode']);
            if (($login['verificationUrl'] ?? null) !== 'https://auth.openai.com/codex/device' || empty($login['loginId']) || empty($login['userCode'])) {
                throw new RuntimeException('Resposta do Codex inválida.');
            }
            Cache::lock($this->key().':lock', 15)->block(5, function () use ($current, $attempt, $login) {
                if ($current()) {
                    $this->remember(['attempt' => $attempt, 'status' => 'waiting', 'code' => $login['userCode']]);
                }
            });
            do {
                $event = $rpc->next(fn () => ! $current());
            } while (($event['method'] ?? '') !== 'account/login/completed' || ($event['params']['loginId'] ?? '') !== $login['loginId']);
            if (empty($event['params']['success']) || ($rpc->call('account/read', ['refreshToken' => false])['account']['type'] ?? '') !== 'chatgpt') {
                throw new RuntimeException('O Codex não confirmou a conta ChatGPT.');
            }
            Cache::lock($this->key().':lock', 15)->block(5, function () use ($current, $attempt, &$keep) {
                if ($current()) {
                    $this->profile()->forceFill(['credentials' => ['attempt' => $attempt]])->saveQuietly();
                    $keep = true;
                    Cache::forget($this->key());
                }
            });
        } catch (\Throwable) {
            Cache::lock($this->key().':lock', 15)->block(5, function () use ($current) {
                if ($current()) {
                    $this->remember(['status' => 'failed']);
                }
            });
        } finally {
            unset($rpc);
            if (! $keep) {
                File::deleteDirectory($home);
            }
        }
    }

    public function disconnect(): void
    {
        Cache::lock($this->key().':use', 240)->block(5, fn () => Cache::lock($this->key().':lock', 20)->block(5, function () {
            Cache::forget($this->key());
            $profile = $this->profile();
            if ($profile->exists) {
                $home = $this->home($profile->credential('attempt'));
                try {
                    $rpc = new CodexRpc($home, time() + 8);
                    $rpc->call('account/logout', []);
                } finally {
                    unset($rpc);
                    $profile->delete();
                    File::deleteDirectory($home);
                }
            }
        }));
    }

    public function complete(string $system, string $prompt, int $maxTokens = 16000): string
    {
        return $this->generate($system, $prompt, null);
    }

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 32000): array
    {
        return json_decode($this->generate($system, $prompt, $schema), true, flags: JSON_THROW_ON_ERROR);
    }

    private function generate(string $system, string $prompt, ?array $schema): string
    {
        return Cache::lock($this->key().':use', 240)->block(5, function () use ($system, $prompt, $schema) {
            $attempt = $this->profile()->credential('attempt');
            if (! $attempt) {
                throw new RuntimeException('Conecte sua conta Codex no Superadmin.');
            }
            $rpc = new CodexRpc($this->home($attempt), time() + 180);
            $thread = $rpc->call('thread/start', ['model' => $this->model(), 'environments' => [], 'sandbox' => 'read-only', 'approvalPolicy' => 'never', 'ephemeral' => true, 'developerInstructions' => $system]);
            $params = ['threadId' => $thread['thread']['id'], 'environments' => [], 'effort' => $this->effort(), 'input' => [['type' => 'text', 'text' => $prompt]]];
            if ($schema !== null) {
                $params['outputSchema'] = $schema;
            }
            $rpc->call('turn/start', $params);
            $text = '';
            do {
                $event = $rpc->next();
                $item = $event['params']['item'] ?? [];
                if (($event['method'] ?? '') === 'item/completed' && ($item['type'] ?? '') === 'agentMessage') {
                    $text = trim($item['text'] ?? '');
                }
            } while (($event['method'] ?? '') !== 'turn/completed');
            if (($event['params']['turn']['status'] ?? '') !== 'completed' || $text === '') {
                throw new RuntimeException('O Codex não concluiu a solicitação. Confira a conexão e os limites de uso no ChatGPT.');
            }

            return $text;
        });
    }
}
