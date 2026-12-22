<?php

/*
 * Roteador do servidor embutido do PHP (php -S) no contêiner app: o mesmo do Laravel
 * (Illuminate/Foundation/resources/server.php), sem escrever o endereço de cada pedido na saída. Os links pessoais
 * (assinatura, nova senha) levam o token no endereço, e o registro de acessos é o RecordAccess (docs/instalacao.md). O
 * ServerRouterTest confere que os dois fazem o mesmo.
 */

$publicPath = getcwd();

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? ''
);

// Arquivo de public/ (imagem, CSS, script): o próprio servidor entrega.
if ($uri !== '/' && file_exists($publicPath.$uri)) {
    return false;
}

require_once $publicPath.'/index.php';
