<?php

/*
 * Assinatura do app do iPhone sem Mac, pela API do App Store Connect (só PHP com openssl e curl):
 *
 *   php ios/scripts/asc.php check        confere a chave da API e se o app já existe no App Store Connect
 *   php ios/scripts/asc.php status       mostra as versões da App Store e os últimos builds (só leitura)
 *   php ios/scripts/asc.php prepare      cria ou atualiza a versão da loja (--version, --build e --screenshots=pasta), com os
 *                                        textos de ios/metadata e o lançamento automático, sem enviar para a revisão
 *   php ios/scripts/asc.php submit       envia a versão preparada (--version e --build) para a revisão da Apple
 *   php ios/scripts/asc.php withdraw     tira da fila da Apple a versão (--version) que ainda espera a revisão, para outra ir no
 *                                        lugar dela; a que já está em revisão não sai por aqui
 *   php ios/scripts/asc.php bundle       registra o Bundle ID e liga Push Notifications e Associated Domains
 *   php ios/scripts/asc.php certificate  cria a chave privada, o pedido (CSR) e o certificado Apple Distribution
 *   php ios/scripts/asc.php profile      cria o perfil App Store do app com esse certificado (e outros, com
 *                                        --extra-certificates=ID,ID, como o gerado pelo Codemagic)
 *   php ios/scripts/asc.php secrets      mostra os valores dos secrets do GitHub Actions (ou grava com --gh)
 *
 * Credenciais (chave de equipe com papel Admin, em App Store Connect › Usuários e acesso › Integrações):
 *   ASC_KEY_ID, ASC_ISSUER_ID e ASC_KEY_PATH (caminho do AuthKey_XXXXXXXXXX.p8), no ambiente ou em --key-id, --issuer, --key.
 * Bundle ID: IOS_BUNDLE_ID ou --bundle (padrão br.com.odsign.app).
 *
 * Tudo o que é criado fica em ios/signing/ (fora do git). A chave privada do certificado nunca sai do seu computador
 * a não ser para o secret do GitHub. Detalhes: docs/modulos/app-ios.md.
 */

const API = 'https://api.appstoreconnect.apple.com';
const PROFILE_NAME = 'ODSign App Store';

$root = dirname(__DIR__, 2);
$dir = "{$root}/ios/signing";
$args = parseArgs(array_slice($argv, 1));
$command = $args['_'][0] ?? 'help';

try {
    match ($command) {
        'check' => check($args),
        'status' => status($args),
        'prepare' => prepare($args, "{$root}/ios/metadata"),
        'submit' => submit($args),
        'withdraw' => withdraw($args),
        'bundle' => bundle($args),
        'certificate' => certificate($args, $dir),
        'profile' => profile($args, $dir),
        'secrets' => secrets($args, $dir),
        default => help(),
    };
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro: '.$e->getMessage().PHP_EOL);
    exit(1);
}

function help(): void
{
    $text = file_get_contents(__FILE__);
    preg_match('#/\*(.*?)\*/#s', (string) $text, $m);
    echo preg_replace('/^ \* ?/m', '', trim($m[1] ?? '')).PHP_EOL;
}

/** @return array<string, mixed> */
function parseArgs(array $argv): array
{
    $out = ['_' => []];
    foreach ($argv as $i => $arg) {
        if (str_starts_with($arg, '--')) {
            [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, true);
            $out[$k] = $v;
        } else {
            $out['_'][] = $arg;
        }
    }

    return $out;
}

function option(array $args, string $name, string $env, ?string $default = null): string
{
    $value = $args[$name] ?? getenv($env) ?: $default;
    if (! is_string($value) || $value === '') {
        throw new RuntimeException("Informe --{$name} ou a variável {$env}.");
    }

    return $value;
}

function out(string $text): void
{
    fwrite(STDOUT, $text.PHP_EOL);
}

function base64Url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

/** Assinatura ECDSA em DER (SEQUENCE de dois INTEGER) para o formato do JWS: R || S de 32 bytes cada. */
function derToJose(string $der): string
{
    $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
    $parts = [];
    for ($i = 0; $i < 2; $i++) {
        $length = ord($der[$offset + 1]);
        $parts[] = str_pad(ltrim(substr($der, $offset + 2, $length), "\x00"), 32, "\x00", STR_PAD_LEFT);
        $offset += 2 + $length;
    }

    return $parts[0].$parts[1];
}

/** JWT da API do App Store Connect: ES256, aud appstoreconnect-v1, validade de 15 minutos (máximo 20). */
function token(array $args): string
{
    static $cache = null;
    if ($cache) {
        return $cache;
    }
    $keyId = option($args, 'key-id', 'ASC_KEY_ID');
    $issuer = option($args, 'issuer', 'ASC_ISSUER_ID');
    $path = option($args, 'key', 'ASC_KEY_PATH');
    $pem = is_readable($path) ? (string) file_get_contents($path) : throw new RuntimeException("Não consegui ler a chave {$path}.");
    $key = openssl_pkey_get_private($pem) ?: throw new RuntimeException('A chave .p8 é inválida.');
    $now = time();
    $segments = [base64Url(json_encode(['alg' => 'ES256', 'kid' => $keyId, 'typ' => 'JWT'])), base64Url(json_encode(['iss' => $issuer, 'iat' => $now, 'exp' => $now + 900, 'aud' => 'appstoreconnect-v1']))];
    openssl_sign(implode('.', $segments), $der, $key, OPENSSL_ALGO_SHA256) || throw new RuntimeException('Não foi possível assinar o JWT.');
    $segments[] = base64Url(derToJose($der));

    return $cache = implode('.', $segments);
}

/**
 * Falha passageira da Apple (429, 5xx ou sem resposta) é tentada de novo, menos no POST, que poderia criar em dobro.
 *
 * @return array<string, mixed>
 */
function api(array $args, string $method, string $path, ?array $body = null, int $try = 1): array
{
    $curl = curl_init(API.$path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => array_filter(['Authorization: Bearer '.token($args), 'Accept: application/json', $body !== null ? 'Content-Type: application/json' : null]),
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
    }
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($method !== 'POST' && $try < 5 && ($response === false || $status === 429 || $status >= 500)) {
        sleep($try * (int) (getenv('ASC_RETRY_SECONDS') ?: 5));

        return api($args, $method, $path, $body, $try + 1);
    }
    if ($method === 'DELETE' && $status === 404) {
        return []; // Já apagado, às vezes pela própria tentativa que voltou com erro.
    }
    if ($response === false) {
        throw new RuntimeException('Sem resposta da Apple: '.curl_error($curl));
    }
    $json = $response === '' ? [] : (json_decode((string) $response, true) ?? []);
    if ($status >= 400) {
        $errors = array_map(fn ($e) => ($e['title'] ?? '').': '.($e['detail'] ?? ''), $json['errors'] ?? []);
        throw new RuntimeException("A Apple respondeu {$status} em {$method} {$path}. ".implode(' | ', $errors));
    }

    return $json;
}

function bundleIdentifier(array $args): string
{
    return (string) ($args['bundle'] ?? getenv('IOS_BUNDLE_ID') ?: 'br.com.odsign.app');
}

/** @return array<string, mixed>|null */
function findBundle(array $args): ?array
{
    $identifier = bundleIdentifier($args);
    foreach (api($args, 'GET', '/v1/bundleIds?filter[identifier]='.rawurlencode($identifier).'&limit=200')['data'] ?? [] as $item) {
        if (($item['attributes']['identifier'] ?? '') === $identifier) {
            return $item;
        }
    }

    return null;
}

function check(array $args): void
{
    $identifier = bundleIdentifier($args);
    $apps = api($args, 'GET', '/v1/apps?filter[bundleId]='.rawurlencode($identifier))['data'] ?? [];
    out('Chave da API aceita pela Apple.');
    $bundle = findBundle($args);
    out($bundle ? "Bundle ID {$identifier} registrado." : "Bundle ID {$identifier} ainda não registrado: rode o comando bundle.");
    if ($apps) {
        out("App no App Store Connect: {$apps[0]['attributes']['name']} (Apple ID {$apps[0]['id']}).");
    } else {
        out("O app ainda não existe no App Store Connect. Crie em appstoreconnect.apple.com › Apps › + › Novo app, com o Bundle ID {$identifier} (a API não cria apps).");
    }
}

/** Só leitura: a saída vai para o registro do CI, então nada além de versões, builds e situações. */
function status(array $args): void
{
    $app = api($args, 'GET', '/v1/apps?filter[bundleId]='.rawurlencode(bundleIdentifier($args)))['data'][0]['id'] ?? throw new RuntimeException('App não encontrado.');
    out('Versões da App Store:');
    foreach (api($args, 'GET', "/v1/apps/{$app}/appStoreVersions?filter[platform]=IOS&limit=10&include=build")['data'] ?? [] as $version) {
        $a = $version['attributes'];
        out("  {$a['versionString']}: ".($a['appVersionState'] ?? $a['appStoreState'] ?? '?').", lançamento {$a['releaseType']}");
    }
    out('Últimos builds:');
    $builds = api($args, 'GET', "/v1/builds?filter[app]={$app}&sort=-uploadedDate&limit=5&include=preReleaseVersion,buildBetaDetail");
    $included = array_column($builds['included'] ?? [], null, 'id');
    foreach ($builds['data'] ?? [] as $build) {
        $version = $included[$build['relationships']['preReleaseVersion']['data']['id'] ?? '']['attributes']['version'] ?? '?';
        $beta = $included[$build['relationships']['buildBetaDetail']['data']['id'] ?? '']['attributes']['internalBuildState'] ?? '?';
        out("  {$version} ({$build['attributes']['version']}): {$build['attributes']['processingState']}, TestFlight {$beta}");
    }
    out('Envios para a revisão em aberto:');
    foreach (api($args, 'GET', "/v1/reviewSubmissions?filter[app]={$app}&filter[platform]=IOS&limit=10")['data'] ?? [] as $submission) {
        if (($submission['attributes']['state'] ?? '') !== 'COMPLETE') {
            out('  '.$submission['attributes']['state'].' '.($submission['attributes']['submittedDate'] ?? 'não enviado'));
        }
    }
}

function appId(array $args): string
{
    return api($args, 'GET', '/v1/apps?filter[bundleId]='.rawurlencode(bundleIdentifier($args)))['data'][0]['id'] ?? throw new RuntimeException('App não encontrado.');
}

/** @return array<string, mixed>|null */
function findVersion(array $args, string $app, string $version): ?array
{
    return api($args, 'GET', "/v1/apps/{$app}/appStoreVersions?filter[platform]=IOS&filter[versionString]=".rawurlencode($version))['data'][0] ?? null;
}

/** Texto de uma seção "## Título" de um arquivo de ios/metadata. */
function section(string $markdown, string $title): string
{
    preg_match('/^## '.preg_quote($title, '/').'[^\n]*\n(.*?)(?=^## |\z)/msu', $markdown, $m) || throw new RuntimeException("Seção {$title} não encontrada.");

    return trim($m[1]);
}

function prepare(array $args, string $metadata): void
{
    $number = option($args, 'version', 'APP_VERSION');
    $buildNumber = option($args, 'build', 'APP_BUILD');
    $screenshots = option($args, 'screenshots', 'APP_SCREENSHOTS');

    // Tudo o que é local é conferido antes de mudar qualquer coisa na Apple.
    $texts = (string) file_get_contents("{$metadata}/pt-BR/textos.md");
    $description = section($texts, 'Descrição');
    preg_match('/^Versão '.preg_quote($number, '/').'\b[^\n]*:\n(.*?)(?=^Versão \d|\z)/msu', section($texts, 'Novidades desta versão'), $m) || throw new RuntimeException("Sem novidades da {$number} em textos.md.");
    $news = trim($m[1]);
    preg_match('/```\n(.*?)\n```/s', section((string) file_get_contents("{$metadata}/revisao.md"), 'Notas para o revisor'), $m) || throw new RuntimeException('Sem as notas para o revisor.');
    $notes = trim($m[1]);
    $sets = [];
    foreach (['APP_IPHONE_67' => 'iphone-17-pro-max', 'APP_IPHONE_61' => 'iphone-17-pro'] as $type => $folder) {
        $sets[$type] = glob("{$screenshots}/{$folder}/0[1-5]-*.png") ?: [];
        count($sets[$type]) === 5 || throw new RuntimeException("Esperava 5 capturas em {$folder}.");
    }

    $app = appId($args);
    $build = api($args, 'GET', "/v1/builds?filter[app]={$app}&filter[version]=".rawurlencode($buildNumber).'&filter[preReleaseVersion.version]='.rawurlencode($number))['data'][0] ?? throw new RuntimeException('Build não encontrado nesta versão.');
    $build['attributes']['processingState'] === 'VALID' || throw new RuntimeException('O build ainda não foi processado.');

    $version = findVersion($args, $app, $number) ?? reuseOpenVersion($args, $app, $number) ?? api($args, 'POST', '/v1/appStoreVersions', ['data' => [
        'type' => 'appStoreVersions',
        'attributes' => ['platform' => 'IOS', 'versionString' => $number, 'releaseType' => 'AFTER_APPROVAL'],
        'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $app]]],
    ]])['data'];
    $id = $version['id'];
    // Sai sozinha para os clientes quando a Apple aprova (24/12/2026), também a versão que já existia como manual.
    if (($version['attributes']['releaseType'] ?? '') !== 'AFTER_APPROVAL') {
        api($args, 'PATCH', "/v1/appStoreVersions/{$id}", ['data' => ['type' => 'appStoreVersions', 'id' => $id, 'attributes' => ['releaseType' => 'AFTER_APPROVAL']]]);
    }
    api($args, 'PATCH', "/v1/appStoreVersions/{$id}/relationships/build", ['data' => ['type' => 'builds', 'id' => $build['id']]]);
    out("Versão {$number} com o build {$buildNumber}.");

    $locale = null;
    foreach (api($args, 'GET', "/v1/appStoreVersions/{$id}/appStoreVersionLocalizations")['data'] ?? [] as $item) {
        $locale = $item['attributes']['locale'] === 'pt-BR' ? $item['id'] : $locale;
    }
    $locale ?? throw new RuntimeException('A versão não tem os textos em pt-BR.');
    api($args, 'PATCH', "/v1/appStoreVersionLocalizations/{$locale}", ['data' => ['type' => 'appStoreVersionLocalizations', 'id' => $locale, 'attributes' => ['description' => $description, 'whatsNew' => $news]]]);
    out('Descrição e novidades atualizadas.');

    $review = api($args, 'GET', "/v1/appStoreVersions/{$id}/appStoreReviewDetail")['data'] ?? null;
    if (! $review || empty($review['attributes']['demoAccountRequired']) || empty($review['attributes']['demoAccountName'])) {
        throw new RuntimeException('A versão não herdou a conta de demonstração: preencha no App Store Connect.');
    }
    api($args, 'PATCH', "/v1/appStoreReviewDetails/{$review['id']}", ['data' => ['type' => 'appStoreReviewDetails', 'id' => $review['id'], 'attributes' => ['notes' => $notes]]]);
    out('Conta de demonstração presente e notas do revisor atualizadas.');

    $existing = [];
    foreach (api($args, 'GET', "/v1/appStoreVersionLocalizations/{$locale}/appScreenshotSets")['data'] ?? [] as $set) {
        $existing[$set['attributes']['screenshotDisplayType']] = $set['id'];
    }
    foreach ($sets as $type => $files) {
        $set = $existing[$type] ?? api($args, 'POST', '/v1/appScreenshotSets', ['data' => [
            'type' => 'appScreenshotSets',
            'attributes' => ['screenshotDisplayType' => $type],
            'relationships' => ['appStoreVersionLocalization' => ['data' => ['type' => 'appStoreVersionLocalizations', 'id' => $locale]]],
        ]])['data']['id'];
        replaceScreenshots($args, $set, $files);
        out("Capturas {$type}: ".count($files).' novas no lugar das antigas.');
    }
    out('Outros tamanhos de captura na versão: '.(implode(', ', array_diff(array_keys($existing), array_keys($sets))) ?: 'nenhum').'.');
}

/**
 * A Apple só deixa uma versão aberta por vez: a que saiu da fila (withdraw) ou foi recusada recebe o número novo, com os
 * textos e a conta de demonstração que já tinha. Sem versão aberta, nulo: o prepare cria outra.
 *
 * @return array<string, mixed>|null
 */
function reuseOpenVersion(array $args, string $app, string $number): ?array
{
    foreach (api($args, 'GET', "/v1/apps/{$app}/appStoreVersions?filter[platform]=IOS&limit=10")['data'] ?? [] as $version) {
        $state = $version['attributes']['appVersionState'] ?? '';
        if (! in_array($state, ['PREPARE_FOR_SUBMISSION', 'DEVELOPER_REJECTED', 'REJECTED', 'METADATA_REJECTED', 'INVALID_BINARY'], true)) {
            continue;
        }
        // O build da versão antiga sai antes: ele é de outro número.
        api($args, 'PATCH', "/v1/appStoreVersions/{$version['id']}/relationships/build", ['data' => null]);
        out("A versão {$version['attributes']['versionString']} ({$state}) passa a ser a {$number}.");

        return api($args, 'PATCH', "/v1/appStoreVersions/{$version['id']}", ['data' => ['type' => 'appStoreVersions', 'id' => $version['id'], 'attributes' => ['versionString' => $number]]])['data'];
    }

    return null;
}

/**
 * As antigas só saem depois que a Apple processa todas as novas. A Apple aceita 10 por tamanho: se um preparo interrompido
 * deixou sobras, só o excesso sai antes.
 */
function replaceScreenshots(array $args, string $set, array $files): void
{
    $old = array_column(api($args, 'GET', "/v1/appScreenshotSets/{$set}/appScreenshots?limit=50")['data'] ?? [], 'id');
    while (count($old) + count($files) > 10) {
        api($args, 'DELETE', '/v1/appScreenshots/'.array_shift($old));
    }
    $new = [];
    foreach ($files as $file) {
        $bytes = (string) file_get_contents($file);
        $shot = api($args, 'POST', '/v1/appScreenshots', ['data' => [
            'type' => 'appScreenshots',
            'attributes' => ['fileName' => basename($file), 'fileSize' => strlen($bytes)],
            'relationships' => ['appScreenshotSet' => ['data' => ['type' => 'appScreenshotSets', 'id' => $set]]],
        ]])['data'];
        foreach ($shot['attributes']['uploadOperations'] as $operation) {
            $curl = curl_init($operation['url']);
            curl_setopt_array($curl, [
                CURLOPT_CUSTOMREQUEST => $operation['method'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_HTTPHEADER => array_map(fn ($h) => "{$h['name']}: {$h['value']}", $operation['requestHeaders']),
                CURLOPT_POSTFIELDS => substr($bytes, $operation['offset'], $operation['length']),
            ]);
            curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $status >= 200 && $status < 300 || throw new RuntimeException('Falha ao enviar '.basename($file)." ({$status}).");
        }
        api($args, 'PATCH', "/v1/appScreenshots/{$shot['id']}", ['data' => ['type' => 'appScreenshots', 'id' => $shot['id'], 'attributes' => ['uploaded' => true, 'sourceFileChecksum' => md5($bytes)]]]);
        $new[] = $shot['id'];
    }
    foreach ($new as $id) {
        for ($try = 0; ; $try++) {
            $state = api($args, 'GET', "/v1/appScreenshots/{$id}")['data']['attributes']['assetDeliveryState']['state'] ?? '';
            if ($state === 'COMPLETE') {
                break;
            }
            if ($state === 'FAILED' || $try >= 60) {
                throw new RuntimeException("Captura não processada pela Apple ({$state}).");
            }
            sleep(5);
        }
    }
    foreach ($old as $id) {
        api($args, 'DELETE', "/v1/appScreenshots/{$id}");
    }
    $left = array_column(api($args, 'GET', "/v1/appScreenshotSets/{$set}/appScreenshots?limit=50")['data'] ?? [], 'id');
    $left === $new || throw new RuntimeException('As capturas na Apple não são só as novas, na ordem: confira no App Store Connect.');
}

function withdraw(array $args): void
{
    $number = option($args, 'version', 'APP_VERSION');
    $app = appId($args);
    $version = findVersion($args, $app, $number) ?? throw new RuntimeException("A versão {$number} não existe.");
    $state = $version['attributes']['appVersionState'] ?? '?';
    $state === 'WAITING_FOR_REVIEW' || throw new RuntimeException("A versão {$number} não está na fila ({$state}): nada foi retirado.");
    $found = null;
    foreach (api($args, 'GET', "/v1/reviewSubmissions?filter[app]={$app}&filter[platform]=IOS&filter[state]=WAITING_FOR_REVIEW")['data'] ?? [] as $submission) {
        foreach (api($args, 'GET', "/v1/reviewSubmissions/{$submission['id']}/items?include=appStoreVersion")['data'] ?? [] as $item) {
            $found = ($item['relationships']['appStoreVersion']['data']['id'] ?? null) === $version['id'] ? $submission['id'] : $found;
        }
    }
    $found ?? throw new RuntimeException("Não achei o envio da versão {$number}: nada foi retirado.");
    api($args, 'PATCH', "/v1/reviewSubmissions/{$found}", ['data' => ['type' => 'reviewSubmissions', 'id' => $found, 'attributes' => ['canceled' => true]]]);
    for ($try = 0; $state === 'WAITING_FOR_REVIEW'; $try++) {
        $try < 36 || throw new RuntimeException("A Apple ainda não tirou a versão {$number} da fila: confira com o status.");
        sleep((int) (getenv('ASC_RETRY_SECONDS') ?: 5));
        $state = findVersion($args, $app, $number)['attributes']['appVersionState'] ?? '?';
    }
    out("Versão {$number} fora da fila da Apple: {$state}.");
}

function submit(array $args): void
{
    $number = option($args, 'version', 'APP_VERSION');
    $app = appId($args);
    $version = findVersion($args, $app, $number) ?? throw new RuntimeException("A versão {$number} não existe: rode o prepare.");
    $build = api($args, 'GET', "/v1/appStoreVersions/{$version['id']}/build")['data']['attributes']['version'] ?? '';
    $build === option($args, 'build', 'APP_BUILD') || throw new RuntimeException("A versão está com o build {$build}.");
    $version['attributes']['releaseType'] === 'AFTER_APPROVAL' || throw new RuntimeException('O lançamento da versão não está automático: rode o prepare.');

    $submission = api($args, 'GET', "/v1/reviewSubmissions?filter[app]={$app}&filter[platform]=IOS&filter[state]=READY_FOR_REVIEW")['data'][0] ?? api($args, 'POST', '/v1/reviewSubmissions', ['data' => [
        'type' => 'reviewSubmissions',
        'attributes' => ['platform' => 'IOS'],
        'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $app]]],
    ]])['data'];
    if (! (api($args, 'GET', "/v1/reviewSubmissions/{$submission['id']}/items")['data'] ?? [])) {
        api($args, 'POST', '/v1/reviewSubmissionItems', ['data' => [
            'type' => 'reviewSubmissionItems',
            'relationships' => [
                'reviewSubmission' => ['data' => ['type' => 'reviewSubmissions', 'id' => $submission['id']]],
                'appStoreVersion' => ['data' => ['type' => 'appStoreVersions', 'id' => $version['id']]],
            ],
        ]]);
    }
    $sent = api($args, 'PATCH', "/v1/reviewSubmissions/{$submission['id']}", ['data' => ['type' => 'reviewSubmissions', 'id' => $submission['id'], 'attributes' => ['submitted' => true]]])['data'];
    out("Versão {$number} (build {$build}) enviada para a revisão: {$sent['attributes']['state']}.");
}

function bundle(array $args): void
{
    $identifier = bundleIdentifier($args);
    $bundle = findBundle($args);
    if (! $bundle) {
        $bundle = api($args, 'POST', '/v1/bundleIds', ['data' => ['type' => 'bundleIds', 'attributes' => ['identifier' => $identifier, 'name' => 'ODSign', 'platform' => 'IOS']]])['data'];
        out("Bundle ID {$identifier} registrado.");
    } else {
        out("Bundle ID {$identifier} já registrado.");
    }
    $existing = array_map(fn ($c) => $c['attributes']['capabilityType'] ?? '', api($args, 'GET', "/v1/bundleIds/{$bundle['id']}/bundleIdCapabilities")['data'] ?? []);
    // Antes do perfil: mudar as capacidades depois invalida os perfis do app.
    // APPLE_ID_AUTH é o Iniciar sessão com a Apple (docs/modulos/app-login.md), como app principal.
    $settings = ['APPLE_ID_AUTH' => [['key' => 'APPLE_ID_AUTH_APP_CONSENT', 'options' => [['key' => 'PRIMARY_APP_CONSENT']]]]];
    foreach (['PUSH_NOTIFICATIONS', 'ASSOCIATED_DOMAINS', 'APPLE_ID_AUTH'] as $capability) {
        if (in_array($capability, $existing, true)) {
            out("Capacidade {$capability} já ligada.");

            continue;
        }
        $attributes = ['capabilityType' => $capability] + (isset($settings[$capability]) ? ['settings' => $settings[$capability]] : []);
        api($args, 'POST', '/v1/bundleIdCapabilities', ['data' => ['type' => 'bundleIdCapabilities', 'attributes' => $attributes, 'relationships' => ['bundleId' => ['data' => ['type' => 'bundleIds', 'id' => $bundle['id']]]]]]);
        out("Capacidade {$capability} ligada.");
    }
}

function certificate(array $args, string $dir): void
{
    @mkdir($dir, 0700, true);
    if (is_file("{$dir}/distribution.cer") && ! isset($args['force'])) {
        throw new RuntimeException("Já existe {$dir}/distribution.cer. Use --force para criar outro (a Apple permite poucos certificados de distribuição por equipe).");
    }
    $existing = array_filter(api($args, 'GET', '/v1/certificates?filter[certificateType]=DISTRIBUTION&limit=200')['data'] ?? []);
    if (count($existing) >= 2) {
        out('Atenção: a equipe já tem '.count($existing).' certificados Apple Distribution. Se a Apple recusar, revogue um antigo no portal de desenvolvedores.');
    }
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: throw new RuntimeException('Não foi possível criar a chave.');
    $csr = openssl_csr_new(['commonName' => 'ODSign CI', 'organizationName' => 'ODSign', 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']) ?: throw new RuntimeException('Não foi possível criar o CSR.');
    openssl_csr_export($csr, $csrPem);
    openssl_pkey_export($key, $keyPem);
    $created = api($args, 'POST', '/v1/certificates', ['data' => ['type' => 'certificates', 'attributes' => ['certificateType' => 'DISTRIBUTION', 'csrContent' => $csrPem]]])['data'];
    $der = base64_decode((string) $created['attributes']['certificateContent'], true) ?: throw new RuntimeException('Certificado vazio.');
    file_put_contents("{$dir}/distribution-key.pem", $keyPem);
    chmod("{$dir}/distribution-key.pem", 0600);
    file_put_contents("{$dir}/distribution.cer", $der);
    file_put_contents("{$dir}/certificate-id.txt", $created['id']);
    $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";
    $info = openssl_x509_parse($pem) ?: [];
    $team = $info['subject']['OU'] ?? '';
    if ($team) {
        file_put_contents("{$dir}/team-id.txt", $team);
    }
    out("Certificado Apple Distribution criado (id {$created['id']}), válido até ".date('d/m/Y', (int) ($info['validTo_time_t'] ?? time())).'.');
    out($team ? "Team ID: {$team}" : 'Team ID não encontrado no certificado: confira em developer.apple.com › Membership.');
    out("Arquivos em {$dir}: distribution.cer e distribution-key.pem (guarde em local seguro).");
}

function profile(array $args, string $dir): void
{
    $bundle = findBundle($args) ?? throw new RuntimeException('Registre o Bundle ID antes (comando bundle).');
    $certificateId = is_file("{$dir}/certificate-id.txt") ? trim((string) file_get_contents("{$dir}/certificate-id.txt")) : (string) ($args['certificate'] ?? '');
    if ($certificateId === '') {
        throw new RuntimeException('Crie o certificado antes (comando certificate) ou informe --certificate=<id>.');
    }
    // Outros certificados no mesmo perfil (--extra-certificates=ID,ID): o do Codemagic, que guarda a própria chave.
    $certificates = array_values(array_unique(array_filter([$certificateId, ...explode(',', (string) ($args['extra-certificates'] ?? ''))])));
    foreach (api($args, 'GET', '/v1/profiles?filter[name]='.rawurlencode(PROFILE_NAME).'&limit=200')['data'] ?? [] as $old) {
        api($args, 'DELETE', "/v1/profiles/{$old['id']}");
        out('Perfil antigo removido: '.PROFILE_NAME.'.');
    }
    $created = api($args, 'POST', '/v1/profiles', ['data' => ['type' => 'profiles', 'attributes' => ['name' => PROFILE_NAME, 'profileType' => 'IOS_APP_STORE'], 'relationships' => [
        'bundleId' => ['data' => ['type' => 'bundleIds', 'id' => $bundle['id']]],
        'certificates' => ['data' => array_map(fn ($id) => ['type' => 'certificates', 'id' => $id], $certificates)],
    ]]])['data'];
    @mkdir($dir, 0700, true);
    file_put_contents("{$dir}/ODSign_App_Store.mobileprovision", base64_decode((string) $created['attributes']['profileContent']));
    out('Perfil "'.PROFILE_NAME.'" criado, válido até '.substr((string) ($created['attributes']['expirationDate'] ?? ''), 0, 10).'.');
}

function secrets(array $args, string $dir): void
{
    $cer = (string) @file_get_contents("{$dir}/distribution.cer");
    $key = (string) @file_get_contents("{$dir}/distribution-key.pem");
    $password = bin2hex(random_bytes(24));
    $p12 = '';
    if ($cer !== '' && $key !== '') {
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($cer), 64, "\n")."-----END CERTIFICATE-----\n";
        openssl_pkcs12_export($pem, $p12, $key, $password) || throw new RuntimeException('Não foi possível montar o .p12: o certificado e a chave não combinam.');
    }
    $values = [
        'IOS_DIST_CERT_P12_BASE64' => base64_encode($p12),
        'IOS_DIST_CERT_PASSWORD' => $password,
        'IOS_APPSTORE_PROFILE_BASE64' => base64_encode((string) @file_get_contents("{$dir}/ODSign_App_Store.mobileprovision")),
        'ASC_KEY_ID' => (string) ($args['key-id'] ?? getenv('ASC_KEY_ID') ?: ''),
        'ASC_ISSUER_ID' => (string) ($args['issuer'] ?? getenv('ASC_ISSUER_ID') ?: ''),
        'ASC_KEY_P8_BASE64' => base64_encode((string) @file_get_contents((string) ($args['key'] ?? getenv('ASC_KEY_PATH') ?: ''))),
    ];
    $team = is_file("{$dir}/team-id.txt") ? trim((string) file_get_contents("{$dir}/team-id.txt")) : '';
    foreach ($values as $name => $value) {
        if ($value === '') {
            throw new RuntimeException("Falta o valor de {$name}: rode os comandos certificate e profile e informe a chave da API.");
        }
    }
    if (isset($args['gh'])) {
        foreach ($values as $name => $value) {
            $process = proc_open(['gh', 'secret', 'set', $name], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes);
            fwrite($pipes[0], $value);
            fclose($pipes[0]);
            proc_close($process) === 0 || throw new RuntimeException("gh secret set {$name} falhou.");
        }
        if ($team !== '') {
            passthru('gh variable set IOS_TEAM_ID --body '.escapeshellarg($team), $code);
        }
        out('Secrets gravados no repositório do GitHub (gh). Confira em Settings › Secrets and variables › Actions.');

        return;
    }
    out('Crie estes secrets em Settings › Secrets and variables › Actions do repositório (ou rode de novo com --gh):');
    foreach ($values as $name => $value) {
        out("- {$name}: ".strlen($value).' caracteres (o valor está em '.$dir.'; rode com --print para mostrar)');
        if (isset($args['print'])) {
            out($value);
        }
    }
    out('E a variável (não secreta) IOS_TEAM_ID'.($team !== '' ? " = {$team}" : '').'.');
}
