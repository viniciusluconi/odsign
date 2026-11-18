<?php

namespace Tests;

use App\Models\Envelope;
use App\Models\Setting;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Help\HelpCenter;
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

    /** Artigos da central de ajuda (fica no site, fora do app) no formato do artigos.json, lidos uma vez por execução. */
    protected static ?array $helpArticles = null;

    /**
     * Trava de segurança: com o cache de configuração de produção (config:cache) ou as variáveis do container,
     * o Laravel ignora o phpunit.xml e o RefreshDatabase rodaria no banco real. Para antes de qualquer migração.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $db = $app['config']->get('database.default');
        if ($app->configurationIsCached() || ! $app->environment('testing') || $db !== 'sqlite') {
            throw new \RuntimeException("Testes recusados: ambiente \"{$app->environment()}\", banco \"{$db}\"".($app->configurationIsCached() ? ', configuração em cache' : '').'. Os testes só rodam no SQLite em memória do phpunit.xml.');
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
        // A central de ajuda vem do site (HelpCenter lê o artigos.json); nos testes, a cópia em tests/Fixtures.
        self::$helpArticles ??= (array) json_decode((string) file_get_contents(base_path('tests/Fixtures/artigos.json')), true);
        $this->app->instance(HelpCenter::class, new HelpCenter(self::$helpArticles));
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
