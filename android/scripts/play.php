<?php

/*
 * Envio do app Android ao Google Play pela Google Play Developer API (só PHP com curl), no GitHub Actions:
 *
 *   php android/scripts/play.php status                 mostra as faixas (testes internos, produção...) e as versões
 *   php android/scripts/play.php upload ARQUIVO.aab      envia o AAB e o põe numa faixa (--track, padrão internal),
 *                                                        com as notas da versão de android/metadata/pt-BR/textos.md
 *   php android/scripts/play.php promote                 leva a versão mais nova de uma faixa (--from, padrão internal)
 *                                                        para outra (--to, padrão production), sem enviar AAB de novo;
 *                                                        na produção, vai para a análise do Google (sai sozinha quando
 *                                                        aprovada, sem a publicação gerenciada); --draft deixa rascunho
 *
 * Credencial: PLAY_ACCESS_TOKEN, um token de acesso do Google com o escopo androidpublisher, emitido no GitHub Actions
 * pela federação de identidade do Google Cloud (google-github-actions/auth): nenhuma chave de conta de serviço fica
 * guardada. A conta de serviço precisa estar convidada no Play Console (Usuários e permissões) com permissão de lançar
 * versões. Pacote: PLAY_PACKAGE ou --package (padrão br.com.odsign.app). Detalhes: docs/modulos/app-android.md § 8.
 *
 * Faixas: internal (testes internos, sai na hora para os testadores), production (vai para a análise do Google; com
 * --draft, fica como rascunho para conferir no Play Console antes de enviar).
 */

const API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';
const UPLOAD = 'https://androidpublisher.googleapis.com/upload/androidpublisher/v3/applications/';

$root = dirname(__DIR__, 2);
$args = parseArgs(array_slice($argv, 1));
$command = $args['_'][0] ?? 'help';
$package = (string) ($args['package'] ?? getenv('PLAY_PACKAGE') ?: 'br.com.odsign.app');

try {
    match ($command) {
        'status' => status($package),
        'promote' => promote($package, (string) ($args['from'] ?? 'internal'), (string) ($args['to'] ?? 'production'), isset($args['draft']), "{$root}/android/metadata/pt-BR/textos.md"),
        'upload' => upload($package, (string) ($args['_'][1] ?? ''), (string) ($args['track'] ?? 'internal'), isset($args['draft']), "{$root}/android/metadata/pt-BR/textos.md"),
        default => help(),
    };
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Erro: '.$e->getMessage().PHP_EOL);
    exit(1);
}

function help(): void
{
    echo "Uso: php android/scripts/play.php status | upload ARQUIVO.aab [--track=internal|production] [--draft] | promote [--from=internal] [--to=production] [--draft]\n";
}

function status(string $package): void
{
    $edit = call('POST', API."{$package}/edits", []);
    try {
        foreach ((array) (call('GET', API."{$package}/edits/{$edit['id']}/tracks")['tracks'] ?? []) as $track) {
            echo $track['track'].':'.PHP_EOL;
            foreach ((array) ($track['releases'] ?? []) as $release) {
                echo '  '.($release['name'] ?? '-').' | versões '.implode(', ', (array) ($release['versionCodes'] ?? [])).' | '.($release['status'] ?? '?').PHP_EOL;
            }
        }
    } finally {
        call('DELETE', API."{$package}/edits/{$edit['id']}");
    }
}

function upload(string $package, string $file, string $track, bool $draft, string $metadata): void
{
    if (! is_file($file)) {
        throw new RuntimeException("AAB não encontrado: {$file}");
    }
    $edit = call('POST', API."{$package}/edits", []);
    $bundle = call('POST', UPLOAD."{$package}/edits/{$edit['id']}/bundles?uploadType=media", file_get_contents($file), 'application/octet-stream');
    $code = (int) ($bundle['versionCode'] ?? 0);
    if ($code <= 0) {
        throw new RuntimeException('O Google Play não devolveu o código da versão do AAB.');
    }
    $notes = releaseNotes($metadata);
    $release = array_filter([
        'versionCodes' => [(string) $code],
        'status' => $draft ? 'draft' : 'completed',
        'releaseNotes' => $notes !== null ? [['language' => 'pt-BR', 'text' => $notes]] : null,
    ]);
    call('PUT', API."{$package}/edits/{$edit['id']}/tracks/{$track}", ['track' => $track, 'releases' => [$release]]);
    call('POST', API."{$package}/edits/{$edit['id']}:commit", []);
    echo "Versão {$code} enviada à faixa {$track}".($draft ? ' como rascunho' : '').".\n";
    if ($summary = getenv('GITHUB_STEP_SUMMARY')) {
        file_put_contents($summary, "Android: versão {$code} enviada à faixa **{$track}**".($draft ? ' (rascunho)' : '').".\n", FILE_APPEND);
    }
}

function promote(string $package, string $from, string $to, bool $draft, string $metadata): void
{
    $edit = call('POST', API."{$package}/edits", []);
    $source = call('GET', API."{$package}/edits/{$edit['id']}/tracks/{$from}");
    $codes = [];
    foreach ((array) ($source['releases'] ?? []) as $release) {
        foreach ((array) ($release['versionCodes'] ?? []) as $code) {
            $codes[] = (int) $code;
        }
    }
    if ($codes === []) {
        call('DELETE', API."{$package}/edits/{$edit['id']}");

        throw new RuntimeException("Nenhuma versão na faixa {$from}.");
    }
    $code = max($codes);
    $notes = releaseNotes($metadata);
    $release = array_filter([
        'versionCodes' => [(string) $code],
        'status' => $draft ? 'draft' : 'completed',
        'releaseNotes' => $notes !== null ? [['language' => 'pt-BR', 'text' => $notes]] : null,
    ]);
    call('PUT', API."{$package}/edits/{$edit['id']}/tracks/{$to}", ['track' => $to, 'releases' => [$release]]);
    call('POST', API."{$package}/edits/{$edit['id']}:commit", []);
    echo "Versão {$code} levada de {$from} para {$to}".($draft ? ' como rascunho' : '').".\n";
    if ($summary = getenv('GITHUB_STEP_SUMMARY')) {
        file_put_contents($summary, "Android: versão {$code} levada de **{$from}** para **{$to}**".($draft ? ' (rascunho)' : ' (enviada à análise do Google)').".\n", FILE_APPEND);
    }
}

/** O primeiro bloco de "## Notas da versão" (sem a linha "Versão x.y.z (...)"), até 500 caracteres. */
function releaseNotes(string $file): ?string
{
    $text = is_file($file) ? (string) file_get_contents($file) : '';
    if (! preg_match('/^## Notas da versão.*?\n(.*?)(?=^## |\z)/ms', $text, $section)) {
        return null;
    }
    $blocks = preg_split('/\n(?=Versão \d)/', trim($section[1]));
    $first = preg_replace('/^Versão [^\n]*\n+/', '', trim($blocks[0] ?? ''));
    $first = trim((string) $first);

    return $first !== '' ? mb_substr($first, 0, 500) : null;
}

/** @return array<string, mixed> */
function call(string $method, string $url, mixed $body = null, string $type = 'application/json'): array
{
    $token = getenv('PLAY_ACCESS_TOKEN') ?: throw new RuntimeException('Falta PLAY_ACCESS_TOKEN (token de acesso do Google com o escopo androidpublisher).');
    $curl = curl_init($url);
    $headers = ["Authorization: Bearer {$token}", 'Accept: application/json'];
    $options = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 600];
    if ($body !== null && $method !== 'GET' && $method !== 'DELETE') {
        $options[CURLOPT_POSTFIELDS] = is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers[] = "Content-Type: {$type}";
    }
    curl_setopt_array($curl, $options + [CURLOPT_HTTPHEADER => $headers]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($response === false) {
        throw new RuntimeException('Sem resposta do Google Play: '.curl_error($curl));
    }
    $json = $response === '' ? [] : json_decode((string) $response, true);
    if ($status >= 400) {
        $message = is_array($json) ? ($json['error']['message'] ?? $response) : $response;
        throw new RuntimeException("Google Play respondeu {$status}: {$message}");
    }

    return is_array($json) ? $json : [];
}

/** @return array<string|int, mixed> */
function parseArgs(array $argv): array
{
    $args = ['_' => []];
    foreach ($argv as $arg) {
        if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $arg, $m)) {
            $args[$m[1]] = $m[2] ?? true;
        } else {
            $args['_'][] = $arg;
        }
    }

    return $args;
}
