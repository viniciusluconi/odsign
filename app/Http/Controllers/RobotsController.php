<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt do app e do domínio da verificação: telas logadas e links de assinatura fora dos buscadores; o cadastro, o
 * login e a verificação pública (verificar.odsign.com.br) podem ser abertos pelo robô (para ele ver o noindex de cada página, App\Http\Middleware\AppHeaders).
 */
class RobotsController extends Controller
{
    public function app(): Response
    {
        $verify = filled(config('site.verify_domain')) ? '' : "Allow: /verificar\n";

        return $this->robots("User-agent: *\nDisallow: /\n{$verify}Allow: /cadastro\nAllow: /login\n");
    }

    /** Domínio da verificação pública (verificar.odsign.com.br): a página aberta ao robô; o noindex de cada resultado vem do AppHeaders. */
    public function verify(): Response
    {
        return $this->robots("User-agent: *\nAllow: /\n");
    }

    /** Domínio curto (ods.li): nenhum robô abre um link pessoal de assinatura; os dos clientes, sim, para a prévia do destino aparecer. */
    public function short(): Response
    {
        return $this->robots("User-agent: *\nDisallow: /s/\nAllow: /\n");
    }

    protected function robots(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
