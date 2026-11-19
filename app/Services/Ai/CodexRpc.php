<?php

namespace App\Services\Ai;

use App\Support\Hosting;
use RuntimeException;

/** Um app-server oficial por operação, via stdio. O Codex mantém os tokens no diretório privado do titular. */
final class CodexRpc
{
    private array $pipes = [];

    private $process;

    private int $id = 0;

    public static function binary(): ?string
    {
        return Hosting::binary(config('hosting.codex'), is_file(storage_path('codex-bin/codex')) ? storage_path('codex-bin/codex') : 'codex');
    }

    public function __construct(string $home, private int $deadline)
    {
        $bin = self::binary();
        if (! $bin || ! Hosting::canSpawn()) {
            throw new RuntimeException('Instale o Codex CLI no servidor para conectar.');
        }
        $this->process = proc_open([$bin, 'app-server', '--listen', 'stdio://', '-c', 'cli_auth_credentials_store="file"', '--disable', 'apps', '--disable', 'plugins', '--disable', 'shell_tool', '--disable', 'multi_agent', '--disable', 'image_generation'],
            [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']], $this->pipes, $home,
            ['HOME' => $home, 'CODEX_HOME' => $home, 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C.UTF-8']);
        if (! is_resource($this->process)) {
            throw new RuntimeException('Não foi possível iniciar o Codex.');
        }
        stream_set_blocking($this->pipes[1], false);
        $this->call('initialize', ['clientInfo' => ['name' => 'odsign', 'title' => 'ODSign', 'version' => '1.0'], 'capabilities' => ['experimentalApi' => true]]);
        $this->send(['method' => 'initialized']);
    }

    private function send(array $message): void
    {
        $line = json_encode($message, JSON_THROW_ON_ERROR)."\n";
        if (fwrite($this->pipes[0], $line) !== strlen($line)) {
            throw new RuntimeException('A conexão local com o Codex foi interrompida.');
        }
        fflush($this->pipes[0]);
    }

    public function next(?callable $canceled = null): array
    {
        $line = '';
        while (time() < $this->deadline && ! feof($this->pipes[1])) {
            if ($canceled && $canceled()) {
                break;
            }
            $read = [$this->pipes[1]];
            $write = $except = null;
            if (stream_select($read, $write, $except, 1) !== 1) {
                continue;
            }
            $chunk = fgets($this->pipes[1]);
            if ($chunk !== false) {
                $line .= $chunk;
                if (str_ends_with($line, "\n")) {
                    $message = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                    if (isset($message['method'], $message['id'])) {
                        throw new RuntimeException('O Codex solicitou uma ferramenta externa.');
                    }

                    return $message;
                }
            }
        }
        throw new RuntimeException('A sessão do Codex expirou ou foi interrompida.');
    }

    public function call(string $method, array $params): array
    {
        $id = ++$this->id;
        $this->send(['method' => $method, 'params' => (object) $params, 'id' => $id]);
        do {
            $message = $this->next();
        } while (($message['id'] ?? null) !== $id);
        if (isset($message['error'])) {
            throw new RuntimeException('O Codex recusou a operação. Confira a autorização e os limites da conta.');
        }

        return $message['result'] ?? [];
    }

    public function __destruct()
    {
        if (is_resource($this->process)) {
            foreach ($this->pipes as $pipe) {
                fclose($pipe);
            }
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }
}
