<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Do proxy reverso, o app usa o IP, o host, a porta e o protocolo; o resto que chega no pedido não muda endereço nenhum. */
class ProxyHeadersTest extends TestCase
{
    protected const OURS = ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => 'app.odsign.test', 'X-Forwarded-Port' => '443', 'X-Forwarded-Proto' => 'https'];

    public function test_only_the_headers_our_proxy_sends_count(): void
    {
        Route::get('/_proxy', fn (Request $r) => [$r->ip(), url('/login')]);
        $this->get('/_proxy', self::OURS)->assertExactJson(['203.0.113.7', 'https://app.odsign.test/login']);
        foreach (['X-Forwarded-Prefix' => '/outro', 'Forwarded' => 'for=198.51.100.9;host=outro.test;proto=http'] as $header => $value) {
            $this->get('/_proxy', self::OURS + [$header => $value])->assertExactJson(['203.0.113.7', 'https://app.odsign.test/login']);
            $this->get('/envelopes', self::OURS + [$header => $value])->assertRedirect('https://app.odsign.test/login');
        }
    }

    public function test_the_edge_replaces_what_the_visitor_sends_in_those_headers(): void
    {
        foreach (['docker/nginx/odsign-app.conf', 'docker/nginx/odsign-curto.conf', 'docker/waf/site.conf.template'] as $file) {
            $conf = (string) file_get_contents(base_path($file));
            foreach ([...array_keys(self::OURS), 'X-Forwarded-Prefix', 'Forwarded', 'X-ODSign-Client-Port'] as $header) {
                $this->assertMatchesRegularExpression('/^\s*proxy_set_header '.$header.' /m', $conf, "{$file}: {$header}");
            }
        }
    }
}
