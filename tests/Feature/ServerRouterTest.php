<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * O servidor do contêiner app (docker-compose.yml) roda o roteador do ODSign: o do Laravel sem o registro do endereço de
 * cada pedido, que leva o token dos links pessoais. Os acessos ficam no RecordAccess, sem o endereço.
 */
class ServerRouterTest extends TestCase
{
    protected const ROUTER = 'docker/php/server.php';

    public function test_the_app_container_runs_our_router_with_a_log_of_limited_size(): void
    {
        // O bloco do serviço app, até o próximo serviço.
        $this->assertSame(1, preg_match('/^  app:\n(.*?)^  \w+:\n/ms', File::get(base_path('docker-compose.yml')), $app));

        $this->assertStringContainsString('command: sh -c "cd public && exec php -S 0.0.0.0:8000 ../'.self::ROUTER.'"', $app[1]);
        // A pasta docker/ entra no contêiner pelo volume: o roteador vale sem reconstruir a imagem.
        $this->assertStringContainsString('- ./docker:/var/www/html/docker:ro', $app[1]);
        $this->assertMatchesRegularExpression('/^    logging:\n.*max-size: \d+m\n.*max-file: "\d+"\n/ms', $app[1]);
    }

    public function test_the_router_is_the_one_of_laravel_without_the_address(): void
    {
        $laravel = php_strip_whitespace(base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'));
        $silent = preg_replace('/\$formattedDateTime = .*file_put_contents\([^;]*\);\s*/s', '', $laravel, count: $removed);

        $this->assertSame(1, $removed, 'o roteador do Laravel mudou: confira '.self::ROUTER);
        $this->assertSame(trim((string) $silent), trim(php_strip_whitespace(base_path(self::ROUTER))));
    }

    public function test_it_serves_the_app_and_the_files_without_writing_the_address(): void
    {
        $public = storage_path('framework/testing/public-'.uniqid());
        File::ensureDirectoryExists($public);
        File::put("{$public}/index.php", '<?php echo "app ".$_SERVER["REQUEST_URI"];');
        File::put("{$public}/arquivo.txt", 'arquivo');
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $address = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $server = new Process([PHP_BINARY, '-S', $address, base_path(self::ROUTER)], $public);
        try {
            $server->start();
            for ($i = 0; $i < 100 && ! ($up = @stream_socket_client("tcp://{$address}")); $i++) {
                usleep(50_000);
            }
            $this->assertNotFalse($up ?? false, $server->getErrorOutput());

            $this->assertSame('app /assinar/TOKEN-PESSOAL?x=1', file_get_contents("http://{$address}/assinar/TOKEN-PESSOAL?x=1"));
            $this->assertSame('app /', file_get_contents("http://{$address}/"));
            $this->assertSame('arquivo', file_get_contents("http://{$address}/arquivo.txt"));
        } finally {
            $server->stop(2);
            File::deleteDirectory($public);
        }
        $output = $server->getOutput().$server->getErrorOutput();
        $this->assertStringContainsString('arquivo.txt', $output, 'a saída do servidor foi lida');
        $this->assertStringNotContainsString('TOKEN-PESSOAL', $output);
    }
}
