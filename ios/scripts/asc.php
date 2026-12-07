<?php

/*
 * Assinatura do app do iPhone sem Mac, pela API do App Store Connect (só PHP com openssl e curl):
 *
 *   php ios/scripts/asc.php check        confere a chave da API e se o app já existe no App Store Connect
 *   php ios/scripts/asc.php status       mostra as versões da App Store e os últimos builds (só leitura)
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

/** @return array<string, mixed> */
function api(array $args, string $method, string $path, ?array $body = null): array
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
    $values = [
        'IOS_DIST_CERT_BASE64' => base64_encode((string) @file_get_contents("{$dir}/distribution.cer")),
        'IOS_DIST_KEY_BASE64' => base64_encode((string) @file_get_contents("{$dir}/distribution-key.pem")),
        'IOS_PROFILE_BASE64' => base64_encode((string) @file_get_contents("{$dir}/ODSign_App_Store.mobileprovision")),
        'ASC_KEY_ID' => (string) ($args['key-id'] ?? getenv('ASC_KEY_ID') ?: ''),
        'ASC_ISSUER_ID' => (string) ($args['issuer'] ?? getenv('ASC_ISSUER_ID') ?: ''),
        'ASC_PRIVATE_KEY_BASE64' => base64_encode((string) @file_get_contents((string) ($args['key'] ?? getenv('ASC_KEY_PATH') ?: ''))),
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
