<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt do app e do endereço do login: telas logadas e links de assinatura fora dos buscadores; o cadastro, o login
 * e a verificação pública podem ser abertos pelo robô (para ele ver o noindex de cada página, App\Http\Middleware\AppHeaders).
 */
class RobotsController extends Controller
{
    public function app(): Response
    {
        return $this->robots("User-agent: *\nDisallow: /\nAllow: /verificar\nAllow: /cadastro\nAllow: /login\n");
    }

    public function secure(): Response
    {
        return $this->robots("User-agent: *\nAllow: /login\nAllow: /cadastro\nDisallow: /\n");
    }

    protected function robots(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
