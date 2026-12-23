<?php

namespace Tests;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Envelope;
use App\Models\Setting;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Support\Dates;
use App\Support\Installation;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Marca a instalação como concluída (os testes de /instalar desligam isto). */
    protected bool $installed = true;

    /**
     * Trava de segurança: com o cache de configuração de produção (config:cache) ou as variáveis do container,
     * o Laravel ignora o phpunit.xml e o RefreshDatabase rodaria no banco real. Para antes de qualquer migração.
     * O CI repete a suíte no PostgreSQL da produção (TEST_PGSQL_DATABASE): só num banco local cujo nome começa com
     * "odsign_teste", criado para isso e apagado a cada rodada.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $db = $config->get('database.default');
        if ($app->configurationIsCached() || ! $app->environment('testing') || $db !== 'sqlite') {
            throw new \RuntimeException("Testes recusados: ambiente \"{$app->environment()}\", banco \"{$db}\"".($app->configurationIsCached() ? ', configuração em cache' : '').'. Os testes só rodam no SQLite em memória do phpunit.xml.');
        }
        if ($name = (string) getenv('TEST_PGSQL_DATABASE')) {
            if (! str_starts_with($name, 'odsign_teste')) {
                throw new \RuntimeException("Testes recusados: o banco \"{$name}\" não começa com \"odsign_teste\".");
            }
            $config->set('database.connections.pgsql', array_merge($config->get('database.connections.pgsql'), [
                'url' => null, 'host' => '127.0.0.1', 'port' => getenv('TEST_PGSQL_PORT') ?: 5432, 'database' => $name,
                'username' => getenv('TEST_PGSQL_USERNAME') ?: 'odsign', 'password' => getenv('TEST_PGSQL_PASSWORD') ?: 'odsign',
            ]));
            $config->set(['database.default' => 'pgsql', 'queue.failed.database' => 'pgsql', 'queue.batching.database' => 'pgsql']);
            $app['db']->purge();
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Installation::reset();
        Tenant::clear();
        Storage::fake('local');
        Mail::fake();
        app(FeatureManager::class)->sync();
        if ($this->installed) {
            Setting::put('installed_at', now()->toIso8601String());
        }
        $this->withoutVite();
    }

    /**
     * Versão das telas que o navegador manda (X-Inertia-Version) ao abrir uma página: com as telas compiladas em public/build, o
     * pedido sem ela volta com 409, para recarregar, em vez da resposta da rota.
     */
    protected function screenVersion(): string
    {
        return (string) app(HandleInertiaRequests::class)->version(request());
    }

    /** 9h de Brasília do dia seguinte: os lembretes e os avisos de prazo só saem das 8h às 20h, a qualquer hora que a suíte rode. */
    protected function startInTheMorning(): void
    {
        $this->travelTo(now(Dates::tz())->addDay()->setTime(9, 0)->utc());
    }

    /**
     * Campos posicionados no envelope (envelopes antigos e API), como a tela de campos fazia antes de sair do fluxo:
     * grava pelo EnvelopeService e devolve as pendências de envio.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<string>
     */
    protected function syncFields(Envelope $envelope, array $fields): array
    {
        $service = app(EnvelopeService::class);
        $service->syncFields($envelope, $fields);

        return $service->sendErrors($envelope->fresh());
    }

    protected function fixturePdf(string $name = 'contrato.pdf'): UploadedFile
    {
        return new UploadedFile(base_path('tests/Fixtures/contrato-teste.pdf'), $name, 'application/pdf', null, true);
    }
}
