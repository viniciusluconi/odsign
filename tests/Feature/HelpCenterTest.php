<?php

namespace Tests\Feature;

use App\Services\Help\HelpCenter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Central de ajuda lida do site (artigos.json): busca, artigo em Markdown, cache e a cópia em storage quando a central não
 * responde; sem cópia nenhuma, a central fica vazia sem derrubar quem usa.
 */
class HelpCenterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['site.docs_domain' => 'docs.odsign.com.br']);
    }

    public function test_invalid_remote_articles_preserve_the_last_valid_copy(): void
    {
        Storage::fake('local');
        Cache::forget(HelpCenter::CACHE_KEY);
        $fixture = (string) file_get_contents(base_path('tests/Fixtures/artigos.json'));
        Storage::disk('local')->put(HelpCenter::COPY, $fixture);
        Http::fake(['*' => Http::response(['articles' => [['title' => 'Artigo incompleto']]])]);

        $help = new HelpCenter;
        $this->assertNotNull($help->markdown('codigo-nao-chegou'));
        $this->assertSame($fixture, Storage::disk('local')->get(HelpCenter::COPY));
    }

    public function test_reads_the_site_keeps_a_copy_and_falls_back_to_it(): void
    {
        $fixture = (string) file_get_contents(base_path('tests/Fixtures/artigos.json'));
        $up = true;
        Http::fake(function ($request) use (&$up, $fixture) {
            return $up && $request->url() === 'https://docs.odsign.com.br/artigos.json'
                ? Http::response($fixture, 200, ['Content-Type' => 'application/json'])
                : Http::response('erro', 500);
        });

        $help = new HelpCenter;
        $this->assertTrue($help->available());
        $this->assertNotEmpty($help->categories()[0]['articles']);
        $this->assertSame('codigo-nao-chegou', $help->search('codigo nao chegou', 3)[0]['slug']);
        $this->assertStringContainsString('https://', (string) $help->markdown('codigo-nao-chegou')['url']);
        $this->assertTrue(Storage::disk('local')->exists(HelpCenter::COPY), 'a cópia para quando a central não responder');

        // Central fora do ar: a cópia guardada vale.
        Cache::flush();
        $up = false;
        $this->assertTrue((new HelpCenter)->available());

        // Sem cópia: vazia, sem erro.
        Cache::flush();
        Storage::disk('local')->delete(HelpCenter::COPY);
        $empty = new HelpCenter;
        $this->assertFalse($empty->available());
        $this->assertSame([], $empty->search('assinatura'));
        $this->assertNull($empty->markdown('codigo-nao-chegou'));
    }
}
